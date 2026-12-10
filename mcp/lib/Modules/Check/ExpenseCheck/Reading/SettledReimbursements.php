<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;

/** Projects the exact native payable portion of a settled claim, under its finance role. */
final class SettledReimbursements {
    public function __construct(private ExpenseCheckAccess $access, private ExpenseCheckNativeServices $native) {}

    public function requireFinance(string $uid): void {
        $this->access->assertAppAccess($uid);
        if (!$this->native->accessControl()->isFinance($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function find(int $claimId, string $uid): ?array {
        $this->requireFinance($uid);
        $claim = $this->native->claims()->findByIdRaw($claimId);
        if ($claim === null || (int)$claim->getId() !== $claimId || $claim->getStatus() !== 'settled') {
            return null;
        }
        $batchId = (int)$claim->getBatchId();
        $paidReference = (string)$claim->getSettlementRef();
        $settledAt = $claim->getSettledAt();
        if ($batchId < 1 || $paidReference === '' || !$settledAt instanceof \DateTimeInterface) {
            return null;
        }
        $row = null;
        foreach ($this->native->settlementRows()->findByBatch($batchId) as $candidate) {
            if ((int)$candidate->getClaimId() !== $claimId) {
                continue;
            }
            if ($row !== null || (int)$candidate->getBatchId() !== $batchId || $candidate->getPaidRef() !== $paidReference
                || $candidate->getPaidAt()?->getTimestamp() !== $settledAt->getTimestamp()) {
                return null;
            }
            $row = $candidate;
        }
        if ($row === null || (int)$row->getId() < 1) {
            return null;
        }
        // ExpenseCheck's settlement export treats card-paid lines as a separate channel.
        $payable = [];
        foreach ($this->native->lines()->findByClaim($claimId) as $line) {
            if ($line->getReimbursable() === 1) {
                $payable[] = $line->getAmountMinor();
            }
        }
        $amount = array_sum($payable);
        $currency = $claim->getCurrency();
        if (!is_int($amount) || $amount < 1 || $amount !== $claim->getReimbursableTotalMinor()
            || preg_match('/^[A-Z]{3}$/D', $currency) !== 1) {
            return null;
        }
        return [
            'claimId' => $claimId, 'batchId' => $batchId, 'settlementRowId' => (int)$row->getId(),
            'amountMinor' => $amount, 'currencyCode' => $currency, 'settledOn' => $settledAt->format('Y-m-d'),
        ];
    }
}
