<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Writing;

use DateTimeImmutable;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\NachweisCheck\Access\NachweisCheckAccess;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckErrors;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckNativeServices;

/** Confirmation snapshot and native creation path for an ordinary, non-salary receipt. */
final class NachweisCheckReceipts {
    public function __construct(private NachweisCheckAccess $access, private NachweisCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $projectId = $arguments['projectId'];
        $this->requireBook($projectId, $uid);
        return NachweisCheckErrors::run(function () use ($arguments, $projectId): array {
            $project = $this->native->projects()->getOrFail($projectId);
            $active = $this->native->finplans()->activeFor($projectId);
            if ($active === null || $active->getState() !== 'active') {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $positions = [];
            foreach ($this->native->finplans()->positions($active) as $position) {
                $positions[(int)$position->getId()] = [
                    'id' => (int)$position->getId(), 'code' => (string)$position->getCode(),
                    'title' => (string)$position->getTitle(), 'budgetMinor' => (int)$position->getBudgetMinor(),
                ];
            }
            $splits = $this->normalizeSplits($arguments['splits'], $positions);
            $this->validateAmount($arguments, $splits);
            $duplicate = $this->native->receiptMapper()->findDuplicate(
                $projectId, trim($arguments['vendor']), $arguments['invoiceDate'],
                $arguments['totalMinor'], $arguments['invoiceNo'] ?? null,
            );
            $shownSplits = [];
            foreach ($splits as $split) {
                $shownSplits[] = $positions[$split['position_id']] + [
                    'amountMinor' => $split['amount_minor'], 'note' => $split['note'] ?? '',
                ];
            }
            return [
                'project' => ['id' => $projectId, 'name' => (string)$project->getName()],
                'activePlan' => ['id' => (int)$active->getId(), 'version' => (int)$active->getVersion()],
                'duplicateWarning' => $duplicate !== null,
                'after' => [
                    'vendor' => trim($arguments['vendor']), 'invoiceNo' => $arguments['invoiceNo'] ?? null,
                    'invoiceDate' => $arguments['invoiceDate'], 'paymentDate' => $arguments['paymentDate'] ?? null,
                    'currency' => $arguments['currency'], 'fxRateMilli' => $arguments['fxRateMilli'] ?? null,
                    'totalMinor' => $arguments['totalMinor'], 'taxMinor' => $arguments['taxMinor'],
                    'purpose' => trim($arguments['purpose']), 'kind' => 'receipt', 'splits' => $shownSplits,
                ],
                'nativeSplits' => $splits,
            ];
        });
    }

    public function apply(array $state, string $uid): array {
        return NachweisCheckErrors::run(function () use ($state, $uid): array {
            $after = $state['after'];
            $receipt = $this->native->receipts()->create(
                $state['project']['id'], $after['vendor'], $after['invoiceNo'], $after['invoiceDate'],
                $after['paymentDate'], $after['currency'], $after['fxRateMilli'], $after['totalMinor'],
                $after['taxMinor'], $after['purpose'], null, 'receipt', $state['nativeSplits'], null,
                $uid, false, null,
            );
            return ['receipt' => [
                'id' => (int)$receipt->getId(), 'projectId' => (int)$receipt->getProjectId(),
                'vendor' => (string)$receipt->getVendor(), 'invoiceDate' => $receipt->getInvoiceDate()->format('Y-m-d'),
                'currency' => (string)$receipt->getCurrency(), 'totalMinor' => (int)$receipt->getTotalMinor(),
                'taxMinor' => (int)$receipt->getTaxMinor(), 'kind' => (string)$receipt->getKind(),
                'duplicateFlag' => (bool)$receipt->getDupFlag(), 'splits' => $after['splits'],
            ]];
        });
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $projectId = $arguments['projectId'];
        $this->requireBook($projectId, $uid);
        if (isset($privateRefs['nachweischeck_receipt_id'])) {
            $receipt = NachweisCheckErrors::run(fn () => $this->native->receipts()->getOrFail($projectId, $privateRefs['nachweischeck_receipt_id']));
            if ((int)$receipt->getProjectId() !== $projectId || $receipt->getCreatedBy() !== $uid) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        $receiptId = $result['receipt']['id'] ?? null;
        $projectId = $result['receipt']['projectId'] ?? null;
        if (!is_int($receiptId) || $receiptId < 1 || !is_int($projectId) || $projectId < 1) {
            throw new \LogicException('NachweisCheck returned invalid receipt references.');
        }
        return ['nachweischeck_project_id' => $projectId, 'nachweischeck_receipt_id' => $receiptId];
    }

    private function requireBook(int $projectId, string $uid): void {
        $this->access->assertAppAccess($uid);
        NachweisCheckErrors::run(fn () => $this->native->permissions()->requireBook($projectId, $uid));
    }

    private function normalizeSplits(array $input, array $positions): array {
        if ($input === []) { throw new \InvalidArgumentException('At least one active plan position split is required.'); }
        $out = [];
        foreach ($input as $index => $split) {
            $positionId = $split['positionId'];
            $amount = $split['amountMinor'];
            if (!isset($positions[$positionId])) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
            if ($amount < 1) { throw new \InvalidArgumentException('Each split amount must be a positive integer in minor currency units.'); }
            $row = ['position_id' => $positionId, 'amount_minor' => $amount];
            if (isset($split['note']) && trim($split['note']) !== '') { $row['note'] = trim($split['note']); }
            $out[] = $row;
        }
        return $out;
    }

    private function validateAmount(array $arguments, array $splits): void {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $arguments['invoiceDate'], new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $arguments['invoiceDate']) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM-DD invoice date.');
        }
        $payment = $arguments['paymentDate'] ?? null;
        if ($payment !== null) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $payment, new \DateTimeZone('UTC'));
            if ($date === false || $date->format('Y-m-d') !== $payment) {
                throw new \InvalidArgumentException('Use a valid YYYY-MM-DD payment date.');
            }
        }
        if (!preg_match('/^[A-Z]{3}$/', $arguments['currency'])) {
            throw new \InvalidArgumentException('Currency must be an uppercase three-letter code.');
        }
        $fx = $arguments['fxRateMilli'] ?? null;
        if ($arguments['currency'] !== 'EUR' && (!is_int($fx) || $fx < 1)) {
            throw new \InvalidArgumentException('A positive manual FX rate in thousandths is required for foreign currency.');
        }
        if ($arguments['totalMinor'] <= 0 || $arguments['taxMinor'] < 0 || $arguments['taxMinor'] > $arguments['totalMinor']) {
            throw new \InvalidArgumentException('Tax must be between zero and the positive receipt total.');
        }
        if (trim($arguments['vendor']) === '' || trim($arguments['purpose']) === '') {
            throw new \InvalidArgumentException('Vendor and purpose are required.');
        }
        $sum = array_sum(array_column($splits, 'amount_minor'));
        if ($sum !== $arguments['totalMinor']) {
            throw new \InvalidArgumentException('Split amounts must add up exactly to the receipt total.');
        }
    }
}
