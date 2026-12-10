<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;

/** Read adapters for native contract cost rows and the org-shared party directory. */
final class ContractCheckCostPartyReader {
    public function __construct(private ContractCheckAccess $access, private ContractCheckNativeServices $native) {}

    public function costs(int $contractId, string $uid, int $afterId = 0, int $limit = 50): array {
        $this->access->requireAccess($uid);
        $contract = $this->contract($contractId, $uid);
        if (!$this->native->access()->canViewCosts($uid)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $page = $this->native->costs()->listPageForContract($contractId, $afterId, $limit);
        return [
            'contract' => ['id' => (int)$contract->getId(), 'title' => (string)$contract->getTitle(), 'revision' => (int)$contract->toArray()['revision']],
            'items' => array_map(static fn (object $cost): array => $cost->toArray(), $page['items']),
            'limit' => $page['limit'],
            'nextAfterId' => $page['nextAfterId'],
            'currencyRepresentation' => 'amountCents is an integer in the ISO 4217 currency shown on each row; no cross-currency total is inferred.',
        ];
    }

    public function parties(array $arguments, string $uid): array {
        $this->access->requireAccess($uid);
        $search = $arguments['search'] ?? null;
        $includeArchived = $arguments['includeArchived'] ?? false;
        $rows = $this->native->parties()->listForUser($uid, $search, $includeArchived);
        return [
            'items' => array_map(static fn (object $party): array => $party->toArray(), $rows),
            'limit' => 500,
            'truncated' => count($rows) === 500,
        ];
    }

    public function party(int $partyId, string $uid): array {
        $this->access->requireAccess($uid);
        try {
            return ['party' => $this->native->parties()->get($partyId)->toArray()];
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    public function editableContract(int $contractId, string $uid): object {
        $this->access->requireManager($uid);
        $contract = $this->contract($contractId, $uid);
        if (!$this->native->access()->canEditContract($contract, $uid)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $contract;
    }

    public function authorizeCost(int $contractId, ?int $costId, string $uid): void {
        $this->editableContract($contractId, $uid);
        if ($costId === null) { return; }
        try {
            $this->native->costs()->getForContract($contractId, $costId);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    private function contract(int $contractId, string $uid): object {
        try {
            return $this->native->contracts()->getForUser($contractId, $uid);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }
}
