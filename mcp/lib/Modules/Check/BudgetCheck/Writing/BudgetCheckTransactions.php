<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

/** Creates one native ledger transaction after validation by BudgetCheck itself. */
final class BudgetCheckTransactions {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->workspace($workspaceId, $uid);
        $categoryId = (int)$arguments['categoryId'];
        $category = $this->native->categories()->loadForWorkspace($categoryId, $workspaceId);
        if (!is_array($category) || ($category['isActive'] ?? false) !== true) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $payload = [
            'direction' => $arguments['direction'],
            'categoryId' => $categoryId,
            'bookingDate' => $arguments['bookingDate'],
            'amountMinor' => (int)$arguments['amountMinor'],
            'title' => trim((string)$arguments['title']),
            'notes' => isset($arguments['notes']) ? trim((string)$arguments['notes']) : null,
        ];
        $this->native->transactions()->validateCreatePayload($workspaceId, $uid, $payload, $workspace, $category);
        return ['after' => [
            'workspaceId' => $workspaceId,
            'workspaceName' => (string)($workspace['name'] ?? ''),
            'currencyCode' => (string)$workspace['currencyCode'],
            'currencyDecimals' => (int)$workspace['currencyDecimals'],
            'categoryId' => $categoryId,
            'categoryName' => (string)($category['name'] ?? ''),
            'direction' => $payload['direction'],
            'bookingDate' => $payload['bookingDate'],
            'amountMinor' => $payload['amountMinor'],
            'title' => $payload['title'],
            'notes' => $payload['notes'],
        ]];
    }

    public function snapshotUpdate(array $arguments, string $uid, bool $lock): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->workspace($workspaceId, $uid);
        $transactionId = (int)$arguments['transactionId'];
        $existing = $this->native->transactions()->loadForWorkspace($transactionId, $workspaceId);
        if ($existing === null || ($existing['deleted_at'] ?? null) !== null) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $expectedVersion = (int)$arguments['version'];
        if ((int)$existing['version'] !== $expectedVersion) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $changes = [];
        foreach (['title', 'notes', 'amountMinor'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $changes[$field] = $field === 'title' ? trim((string)$arguments[$field]) : $arguments[$field];
            }
        }
        if ($changes === []) { throw new \InvalidArgumentException('Provide at least one transaction field to update.'); }
        if (isset($changes['title']) && trim($changes['title']) === '') { throw new \InvalidArgumentException('Transaction title cannot be empty.'); }
        if (isset($changes['amountMinor']) && (!is_int($changes['amountMinor']) || $changes['amountMinor'] < 1 || $changes['amountMinor'] > 9999999999999)) {
            throw new \InvalidArgumentException('amountMinor must be a positive exact minor-unit amount.');
        }
        $before = [
            'transactionId' => $transactionId,
            'workspaceId' => $workspaceId,
            'version' => $expectedVersion,
            'direction' => (string)$existing['direction'],
            'bookingDate' => (string)$existing['booking_date'],
            'amountMinor' => (int)$existing['amount_minor'],
            'title' => (string)$existing['title'],
            'notes' => $existing['notes'] ?? null,
            'currencyCode' => (string)$workspace['currencyCode'],
            'currencyDecimals' => (int)$workspace['currencyDecimals'],
        ];
        return ['before' => $before, 'after' => $changes];
    }

    public function apply(array $state, string $uid): array {
        $row = $state['after'];
        $workspace = $this->workspace((int)$row['workspaceId'], $uid);
        $category = $this->native->categories()->loadForWorkspace((int)$row['categoryId'], (int)$row['workspaceId']);
        if (!is_array($category)) { throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('BudgetCheck category access changed. Review the transaction again.'); }
        $created = $this->native->transactions()->create(
            (int)$row['workspaceId'], $uid,
            [
                'direction' => $row['direction'], 'categoryId' => $row['categoryId'],
                'bookingDate' => $row['bookingDate'], 'amountMinor' => $row['amountMinor'],
                'title' => $row['title'], 'notes' => $row['notes'],
            ],
            $workspace,
            $category,
        );
        return [
            'workspaceId' => (int)$row['workspaceId'],
            'transactionId' => (int)$created['id'],
            'version' => (int)($created['version'] ?? 1),
            'direction' => (string)$created['direction'],
            'bookingDate' => (string)$created['bookingDate'],
            'amount' => $created['amount'] ?? null,
            'currencyCode' => (string)$row['currencyCode'],
        ];
    }

    public function applyUpdate(array $state, string $uid): array {
        $before = $state['before'];
        $workspace = $this->workspace((int)$before['workspaceId'], $uid);
        $existing = $this->native->transactions()->loadForWorkspace((int)$before['transactionId'], (int)$before['workspaceId']);
        if ($existing === null) { throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('BudgetCheck transaction access changed. Review it again.'); }
        $payload = $state['after'] + ['version' => (int)$before['version']];
        try {
            $updated = $this->native->transactions()->update((int)$before['transactionId'], $uid, $payload, $workspace);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) { throw new ToolFailure(ToolFailure::CONFLICT); }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
            throw $failure;
        }
        return [
            'workspaceId' => (int)$before['workspaceId'],
            'transactionId' => (int)$before['transactionId'],
            'version' => (int)($updated['version'] ?? ((int)$before['version'] + 1)),
            'direction' => (string)($updated['direction'] ?? $before['direction']),
            'bookingDate' => (string)($updated['bookingDate'] ?? $before['bookingDate']),
            'amount' => $updated['amount'] ?? null,
            'currencyCode' => (string)$before['currencyCode'],
        ];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $workspaceId = $privateRefs['budgetcheck_workspace_id'] ?? (int)$arguments['workspaceId'];
        if ($workspaceId !== (int)$arguments['workspaceId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $this->workspace($workspaceId, $uid);
        if (isset($privateRefs['budgetcheck_transaction_id'])) {
            $row = $this->native->transactions()->loadForWorkspace((int)$privateRefs['budgetcheck_transaction_id'], $workspaceId);
            if ($row === null || (int)$row['workspace_id'] !== $workspaceId) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        }
    }

    public function references(array $result): array {
        $workspaceId = $result['workspaceId'] ?? null;
        $transactionId = $result['transactionId'] ?? null;
        if (!is_int($workspaceId) || $workspaceId < 1 || !is_int($transactionId) || $transactionId < 1) {
            throw new \LogicException('BudgetCheck did not return valid transaction references.');
        }
        return ['budgetcheck_workspace_id' => $workspaceId, 'budgetcheck_transaction_id' => $transactionId];
    }

    private function workspace(int $id, string $uid): array {
        try { return $this->native->workspaces()->getForUser($id, $uid); }
        catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
            throw $failure;
        }
    }
}
