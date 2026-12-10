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
use OCP\IDBConnection;

/** Creates one native ledger transaction after validation by BudgetCheck itself. */
final class BudgetCheckTransactions {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native, private IDBConnection $db) {}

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
        foreach (['title', 'notes', 'amountMinor', 'categoryId', 'direction', 'bookingDate', 'isSpecial', 'externalRef', 'payeeId', 'payeeName', 'bookingStatusId', 'entryAmountBasis', 'vatRateBp'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $changes[$field] = in_array($field, ['title', 'notes', 'externalRef', 'payeeName'], true)
                    ? trim((string)$arguments[$field])
                    : $arguments[$field];
            }
        }
        if ($changes === []) { throw new \InvalidArgumentException('Provide at least one transaction field to update.'); }
        if (array_key_exists('payeeId', $changes) && array_key_exists('payeeName', $changes)) { throw new \InvalidArgumentException('Provide payeeId or payeeName, not both.'); }
        if (isset($changes['title']) && trim($changes['title']) === '') { throw new \InvalidArgumentException('Transaction title cannot be empty.'); }
        if (isset($changes['direction']) && !in_array($changes['direction'], ['income', 'expense'], true)) { throw new \InvalidArgumentException('direction must be income or expense.'); }
        if (isset($changes['bookingDate'])) { self::validDate((string)$changes['bookingDate']); }
        $currentMonth = substr((string)$existing['booking_date'], 0, 7);
        $targetMonth = isset($changes['bookingDate']) ? substr($changes['bookingDate'], 0, 7) : $currentMonth;
        $snapshots = $this->native->snapshots();
        if (($workspace['isClosed'] ?? false) || $snapshots->isMonthClosed($workspaceId, $currentMonth)
            || ($targetMonth !== $currentMonth && $snapshots->isMonthClosed($workspaceId, $targetMonth))) {
            throw new ToolFailure('Reopen the closed month in BudgetCheck to edit this transaction.');
        }
        if (isset($changes['amountMinor']) && (!is_int($changes['amountMinor']) || $changes['amountMinor'] < 1 || $changes['amountMinor'] > 9999999999999)) {
            throw new \InvalidArgumentException('amountMinor must be a positive exact minor-unit amount.');
        }
        if (isset($changes['isSpecial']) && !is_bool($changes['isSpecial'])) { throw new \InvalidArgumentException('isSpecial must be a boolean.'); }
        $categoryId = isset($changes['categoryId']) ? (int)$changes['categoryId'] : (int)$existing['category_id'];
        $category = $this->native->categories()->loadForWorkspace($categoryId, $workspaceId);
        if (!is_array($category)) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $bookingStatus = null;
        if (array_key_exists('bookingStatusId', $changes) && $changes['bookingStatusId'] !== null) {
            foreach ($this->native->bookingStatuses()->listForWorkspace($workspaceId, $uid) as $status) {
                if ((int)$status['id'] === (int)$changes['bookingStatusId']) { $bookingStatus = $status; break; }
            }
            if ($bookingStatus === null) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        }
        $existingPayee = $existing['payee_id'] === null ? null : $this->native->payees()->loadForWorkspace((int)$existing['payee_id'], $workspaceId);
        $before = [
            'transactionId' => $transactionId,
            'workspaceId' => $workspaceId,
            'version' => $expectedVersion,
            'direction' => (string)$existing['direction'],
            'bookingDate' => (string)$existing['booking_date'],
            'amountMinor' => (int)$existing['amount_minor'],
            'title' => (string)$existing['title'],
            'notes' => $existing['notes'] ?? null,
            'categoryId' => (int)$existing['category_id'],
            'isSpecial' => (bool)$existing['is_special'],
            'externalRef' => $existing['external_ref'] ?? null,
            'payeeId' => $existing['payee_id'] === null ? null : (int)$existing['payee_id'],
            'payeeName' => $existingPayee['name'] ?? null,
            'bookingStatusId' => $existing['booking_status_id'] === null ? null : (int)$existing['booking_status_id'],
            'entryAmountBasis' => (string)$existing['entry_amount_basis'],
            'vatRateBp' => $existing['vat_rate_bp'] === null ? null : (int)$existing['vat_rate_bp'],
            'netAmountMinor' => $existing['net_amount_minor'] === null ? null : (int)$existing['net_amount_minor'],
            'vatAmountMinor' => $existing['vat_amount_minor'] === null ? null : (int)$existing['vat_amount_minor'],
            'grossAmountMinor' => $existing['gross_amount_minor'] === null ? null : (int)$existing['gross_amount_minor'],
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
        $categoryId = isset($state['after']['categoryId']) ? (int)$state['after']['categoryId'] : (int)$existing['category_id'];
        $category = $this->native->categories()->loadForWorkspace($categoryId, (int)$before['workspaceId']);
        if (!is_array($category)) { throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('BudgetCheck category access changed. Review the transaction again.'); }
        $bookingStatus = null;
        if (array_key_exists('bookingStatusId', $state['after']) && $state['after']['bookingStatusId'] !== null) {
            foreach ($this->native->bookingStatuses()->listForWorkspace((int)$before['workspaceId'], $uid) as $status) {
                if ((int)$status['id'] === (int)$state['after']['bookingStatusId']) { $bookingStatus = $status; break; }
            }
            if ($bookingStatus === null) { throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('BudgetCheck booking status changed. Review the transaction again.'); }
        }
        try {
            $updated = $this->native->transactions()->update((int)$before['transactionId'], $uid, $payload, $workspace, $category, $bookingStatus);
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

    public function snapshotDelete(array $arguments, string $uid, bool $lock): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->workspace($workspaceId, $uid);
        if (!in_array($workspace['role'] ?? null, ['manager', 'contributor'], true)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if ($lock) {
            if (!$this->db->inTransaction()) {
                throw new \LogicException('BudgetCheck delete preflight must run inside the local write transaction.');
            }
            $lockClass = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            if (!method_exists($lockClass, 'acquire')) {
                throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('The native workspace lock is unavailable.');
            }
            $lockClass::acquire($this->db, $workspaceId);
            $workspace = $this->workspace($workspaceId, $uid);
            if (!in_array($workspace['role'] ?? null, ['manager', 'contributor'], true)) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
        }
        $transactionId = (int)$arguments['transactionId'];
        $existing = $this->native->transactions()->loadForWorkspace($transactionId, $workspaceId);
        if ($existing === null || ($existing['deleted_at'] ?? null) !== null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $expectedVersion = (int)$arguments['version'];
        if ((int)$existing['version'] !== $expectedVersion) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $month = substr((string)$existing['booking_date'], 0, 7);
        if (($workspace['isClosed'] ?? false) || $this->native->snapshots()->isMonthClosed($workspaceId, $month)) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        foreach ($this->native->attachments()->listForTransaction($transactionId, $uid) as $attachment) {
            if ((int)($attachment['sourceFileId'] ?? 0) === 0) {
                throw new \InvalidArgumentException('Remove native-owned receipt attachments in BudgetCheck before deleting this transaction.');
            }
        }
        return ['before' => [
            'workspaceId' => $workspaceId,
            'workspaceName' => (string)($workspace['name'] ?? ''),
            'transactionId' => $transactionId,
            'version' => $expectedVersion,
            'direction' => (string)$existing['direction'],
            'bookingDate' => (string)$existing['booking_date'],
            'amountMinor' => (int)$existing['amount_minor'],
            'title' => (string)$existing['title'],
        ]];
    }

    public function applyDelete(array $state, string $uid): array {
        $before = $state['before'];
        $workspace = $this->workspace((int)$before['workspaceId'], $uid);
        try {
            $this->native->transactions()->delete(
                (int)$before['transactionId'], $uid, $workspace, (int)$before['version'],
            );
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return [
            'workspaceId' => (int)$before['workspaceId'],
            'transactionId' => (int)$before['transactionId'],
            'version' => (int)$before['version'] + 1,
            'deleted' => true,
            'mode' => 'soft_delete',
            'sourceFilesPreserved' => true,
        ];
    }

    public function snapshotPromotePlanned(array $arguments, string $uid, bool $lock): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->workspace($workspaceId, $uid);
        if (!in_array($workspace['role'] ?? null, ['manager', 'contributor'], true)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if ($lock) {
            if (!$this->db->inTransaction()) {
                throw new \LogicException('BudgetCheck promotion preflight must run inside the local write transaction.');
            }
            $lockClass = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            if (!method_exists($lockClass, 'acquire')) {
                throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('The native workspace lock is unavailable.');
            }
            $lockClass::acquire($this->db, $workspaceId);
            $workspace = $this->workspace($workspaceId, $uid);
            if (!in_array($workspace['role'] ?? null, ['manager', 'contributor'], true)) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
        }

        $transactionId = (int)$arguments['transactionId'];
        $transaction = $this->native->transactions()->loadForWorkspace($transactionId, $workspaceId);
        if ($transaction === null || ($transaction['deleted_at'] ?? null) !== null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $version = (int)$arguments['version'];
        if ((int)$transaction['version'] !== $version) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        if (!(bool)($transaction['is_planned'] ?? false)) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $recurringRuleId = (int)($transaction['recurring_rule_id'] ?? 0);
        if ($recurringRuleId < 1) {
            throw new \InvalidArgumentException('Only a planned recurring occurrence can be promoted by this operation.');
        }
        $bookingDate = (string)$transaction['booking_date'];
        if (($workspace['isClosed'] ?? false) || $this->native->snapshots()->isMonthClosed($workspaceId, substr($bookingDate, 0, 7))) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        if ($this->native->transactions()->hasLiveOccurrenceForRecurringDate($workspaceId, $recurringRuleId, $bookingDate, false)) {
            // The native helper deletes a planned twin when a booked twin exists. Refuse before calling it.
            throw new ToolFailure(ToolFailure::CONFLICT);
        }

        return ['before' => [
            'workspaceId' => $workspaceId,
            'workspaceName' => (string)($workspace['name'] ?? ''),
            'transactionId' => $transactionId,
            'version' => $version,
            'recurringRuleId' => $recurringRuleId,
            'bookingDate' => $bookingDate,
            'direction' => (string)$transaction['direction'],
            'amountMinor' => (int)$transaction['amount_minor'],
            'payeeId' => $transaction['payee_id'] === null ? null : (int)$transaction['payee_id'],
            'title' => (string)$transaction['title'],
            'isPlanned' => true,
            'currencyCode' => (string)$workspace['currencyCode'],
            'currencyDecimals' => (int)$workspace['currencyDecimals'],
        ]];
    }

    public function applyPromotePlanned(array $state, string $uid): array {
        $before = $state['before'];
        try {
            $promoted = $this->native->transactions()->promotePlannedRecurringOccurrence(
                (int)$before['workspaceId'],
                $uid,
                (int)$before['recurringRuleId'],
                (string)$before['bookingDate'],
                (string)$before['currencyCode'],
            );
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\BudgetCheck\Exception\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        if (!is_array($promoted) || (int)($promoted['id'] ?? 0) !== (int)$before['transactionId']) {
            // CheckLocalWrite still owns the outer DB transaction, so this rolls back even if native promoted another duplicate row.
            throw new \RuntimeException('BudgetCheck promoted a different planned occurrence; the operation was rolled back.');
        }
        $after = $this->native->transactions()->loadForWorkspace((int)$before['transactionId'], (int)$before['workspaceId']);
        if ($after === null
            || ($after['deleted_at'] ?? null) !== null
            || (int)$after['version'] !== (int)$before['version'] + 1
            || (bool)($after['is_planned'] ?? true)
            || (string)$after['booking_date'] !== (string)$before['bookingDate']
            || (string)$after['direction'] !== (string)$before['direction']
            || (int)$after['amount_minor'] !== (int)$before['amountMinor']
            || ($after['payee_id'] === null ? null : (int)$after['payee_id']) !== $before['payeeId']) {
            throw new \RuntimeException('BudgetCheck changed a planned occurrence unexpectedly; the operation was rolled back.');
        }
        return [
            'workspaceId' => (int)$before['workspaceId'],
            'transactionId' => (int)$before['transactionId'],
            'version' => (int)$after['version'],
            'isPlanned' => false,
            'bookingDate' => (string)$after['booking_date'],
            'direction' => (string)$after['direction'],
            'amount' => $promoted['amount'] ?? null,
            'payeeId' => $before['payeeId'],
            'booked' => true,
            'paymentEvidence' => false,
            'paymentStatus' => 'not_established',
        ];
    }

    public function authorizePromotePlanned(array $arguments, string $uid, array $privateRefs): void {
        $workspaceId = (int)$arguments['workspaceId'];
        $transactionId = (int)$arguments['transactionId'];
        if (($privateRefs['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId
            || ($privateRefs['budgetcheck_transaction_id'] ?? $transactionId) !== $transactionId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $workspace = $this->workspace($workspaceId, $uid);
        if (!in_array($workspace['role'] ?? null, ['manager', 'contributor'], true)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $transaction = $this->native->transactions()->loadForWorkspace($transactionId, $workspaceId);
        if ($transaction === null || ($transaction['deleted_at'] ?? null) !== null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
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

    private static function validDate(string $value): void {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 1) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM-DD date.');
        }
    }
}
