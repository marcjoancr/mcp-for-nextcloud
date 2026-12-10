<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckCostPartyReader;

/** Confirmation-backed access to native CostService rows, scoped through their contract. */
final class ContractCheckCostOperations {
    public function __construct(private ContractCheckCostPartyReader $reader, private ContractCheckNativeServices $native) {}

    public function addSnapshot(array $arguments, string $uid, bool $lock): array {
        $contract = $this->reader->editableContract($arguments['contractId'], $uid);
        $input = self::costInput($arguments);
        $after = self::validate($input);
        return [
            'target' => ['contractId' => (int)$contract->getId(), 'contractTitle' => (string)$contract->getTitle(), 'action' => 'add_cost'],
            'before' => null,
            'after' => $after,
        ];
    }

    public function add(array $state, string $uid): array {
        $contractId = (int)$state['target']['contractId'];
        $cost = $this->native->costs()->add($contractId, $state['after'], $uid);
        return ['cost' => $cost->toArray(), 'contractId' => $contractId];
    }

    public function updateSnapshot(array $arguments, string $uid, bool $lock): array {
        $contract = $this->reader->editableContract($arguments['contractId'], $uid);
        $cost = $this->costAt($arguments['contractId'], $arguments['costId'], $lock);
        if ($lock) {
            $contract = $this->reader->editableContract($arguments['contractId'], $uid);
        }
        $after = self::validate(self::costInput($arguments));
        return [
            'target' => ['contractId' => (int)$contract->getId(), 'costId' => (int)$cost->getId(), 'contractTitle' => (string)$contract->getTitle(), 'action' => 'update_cost'],
            'before' => $cost->toArray(),
            'after' => $after,
        ];
    }

    public function update(array $state, string $uid): array {
        // Recheck the native contract manager/visibility guard while the cost row is still locked.
        $this->reader->editableContract((int)$state['target']['contractId'], $uid);
        $cost = $this->native->costs()->update(
            (int)$state['target']['contractId'], (int)$state['target']['costId'], $state['after'], $uid, $state['before'],
        );
        return ['cost' => $cost->toArray(), 'contractId' => (int)$state['target']['contractId']];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $contractId = (int)($refs['contractcheck_contract_id'] ?? $arguments['contractId']);
        $costId = isset($refs['contractcheck_cost_id']) ? (int)$refs['contractcheck_cost_id'] : null;
        $this->reader->authorizeCost($contractId, $costId, $uid);
    }

    public static function references(array $result): array {
        $contractId = $result['contractId'] ?? null;
        $costId = $result['cost']['id'] ?? null;
        if (!is_int($contractId) || $contractId < 1 || !is_int($costId) || $costId < 1) {
            throw new \LogicException('ContractCheck did not return valid cost references.');
        }
        return ['contractcheck_contract_id' => $contractId, 'contractcheck_cost_id' => $costId];
    }

    private function costAt(int $contractId, int $costId, bool $lock): object {
        try {
            return $lock
                ? $this->native->costs()->getForContractForUpdate($contractId, $costId)
                : $this->native->costs()->getForContract($contractId, $costId);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    private static function costInput(array $arguments): array {
        $input = [];
        foreach (['label', 'amountCents', 'currency', 'interval', 'validFrom', 'validTo'] as $field) {
            if (array_key_exists($field, $arguments)) { $input[$field] = $arguments[$field]; }
        }
        return $input;
    }

    private static function validate(array $input): array {
        try {
            return \OCA\ContractCheck\Service\CostService::validate($input);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\ValidationException')) {
                throw new ToolFailure('Review the cost label, integer cents, ISO currency, interval, and optional validity dates.');
            }
            throw $failure;
        }
    }
}
