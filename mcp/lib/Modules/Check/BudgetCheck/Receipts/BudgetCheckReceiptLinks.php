<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Receipts;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

final class BudgetCheckReceiptLinks {
    private const MAX_PER_TRANSACTION = 10;
    private Closure $lockWorkspace;

    /** @param (Closure(IDBConnection,int):void)|null $lockWorkspace */
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private BudgetCheckReceiptStore $store,
        private BudgetCheckReceiptFiles $files,
        private IDBConnection $db,
        ?Closure $lockWorkspace = null,
    ) {
        $this->lockWorkspace = $lockWorkspace ?? static function (IDBConnection $db, int $workspaceId): void {
            $class = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $class::acquire($db, $workspaceId);
        };
    }

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = $arguments['workspaceId'];
        $transactionId = $arguments['transactionId'];
        // Authorize before acquiring a native workspace lock, then read the current grant and state again.
        $workspace = $this->workspace($workspaceId, $uid);
        if ($lock) {
            ($this->lockWorkspace)($this->db, $workspaceId);
            $workspace = $this->workspace($workspaceId, $uid);
        }
        $transaction = $this->transaction($workspaceId, $transactionId);
        $file = $this->file($uid, $arguments['fileId']);
        if (!$workspace['isActive'] || $workspace['isClosed']
            || $this->native->snapshots()->isMonthClosed($workspaceId, substr($transaction['booking_date'], 0, 7))) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $workspaceKey = self::workspaceKey($workspace);
        $transactionKey = self::transactionKey($transaction);
        $existing = array_filter(
            $this->store->receiptLinks($workspaceKey, [$transactionId]),
            static fn (array $row): bool => $row['transaction_key'] === $transactionKey,
        );
        if (count($existing) >= self::MAX_PER_TRANSACTION || in_array($file['fileId'], array_map('intval', array_column($existing, 'file_id')), true)) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return [
            'target' => [
                'workspaceId' => $workspaceId,
                'workspaceName' => $workspace['name'],
                'workspaceKey' => $workspaceKey,
                'transactionId' => $transactionId,
                'transactionTitle' => $transaction['title'],
                'transactionVersion' => (int)$transaction['version'],
                'transactionKey' => $transactionKey,
            ],
            'after' => ['receipt' => $file],
        ];
    }

    public function apply(array $state, string $uid): array {
        $target = $state['target'];
        $receipt = $state['after']['receipt'];
        $this->store->add(
            $target['workspaceKey'], $target['transactionId'], $target['transactionKey'],
            $receipt['fileId'], $receipt['etag'], $uid,
        );
        unset($receipt['etag']);
        return ['workspaceId' => $target['workspaceId'], 'transactionId' => $target['transactionId'], 'receipt' => $receipt];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        foreach (['workspaceId' => 'workspace_id', 'transactionId' => 'transaction_id', 'fileId' => 'receipt_file_id'] as $argument => $ref) {
            if (isset($refs['budgetcheck_' . $ref]) && $refs['budgetcheck_' . $ref] !== $arguments[$argument]) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
        $workspace = $this->workspace($arguments['workspaceId'], $uid);
        $transaction = $this->transaction($arguments['workspaceId'], $arguments['transactionId']);
        $this->file($uid, $arguments['fileId']);
        if ($refs !== []) {
            foreach ($this->store->receiptLinks(self::workspaceKey($workspace), [$arguments['transactionId']]) as $row) {
                if ($row['transaction_key'] === self::transactionKey($transaction) && (int)$row['file_id'] === $arguments['fileId']) {
                    return;
                }
            }
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        return [
            'budgetcheck_workspace_id' => $result['workspaceId'],
            'budgetcheck_transaction_id' => $result['transactionId'],
            'budgetcheck_receipt_file_id' => $result['receipt']['fileId'],
        ];
    }

    /** @param list<int> $transactionIds @return array<int,list<array>> */
    public function readVisible(int $workspaceId, array $transactionIds, string $uid): array {
        $workspace = $this->access->workspace($workspaceId, $uid);
        $this->files->refreshScope();
        $visible = [];
        $transactions = [];
        $files = [];
        foreach ($this->store->receiptLinks(self::workspaceKey($workspace), $transactionIds) as $row) {
            $transactionId = (int)$row['transaction_id'];
            if (!array_key_exists($transactionId, $transactions)) {
                $transactions[$transactionId] = $this->native->transactions()->loadForWorkspace($transactionId, $workspaceId);
            }
            $transaction = $transactions[$transactionId];
            if ($transaction === null || $transaction['deleted_at'] !== null || $row['transaction_key'] !== self::transactionKey($transaction)) {
                continue;
            }
            $fileId = (int)$row['file_id'];
            if (!array_key_exists($fileId, $files)) {
                $files[$fileId] = $this->files->find($uid, $fileId);
            }
            $file = $files[$fileId];
            if ($file !== null) {
                $file['changedSinceLink'] = $file['etag'] !== $row['file_etag'];
                $file['linkedAt'] = (int)$row['linked_at'];
                unset($file['etag']);
                $visible[$transactionId][] = $file;
            }
        }
        return $visible;
    }

    private function workspace(int $id, string $uid): array {
        $workspace = $this->access->workspace($id, $uid);
        if (!in_array($workspace['role'], ['manager', 'contributor'], true)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $workspace;
    }

    private function transaction(int $workspaceId, int $transactionId): array {
        $transaction = $this->native->transactions()->loadForWorkspace($transactionId, $workspaceId);
        if ($transaction === null || $transaction['deleted_at'] !== null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $transaction;
    }

    private function file(string $uid, int $id): array {
        $this->files->refreshScope();
        return $this->files->find($uid, $id) ?? throw new ToolFailure(ToolFailure::NOT_FOUND);
    }

    private static function workspaceKey(array $workspace): string {
        return hash('sha256', json_encode([$workspace['id'], $workspace['createdBy'], $workspace['createdAt']], JSON_THROW_ON_ERROR));
    }

    private static function transactionKey(array $transaction): string {
        return hash('sha256', json_encode([(int)$transaction['id'], $transaction['created_by'], $transaction['created_at']], JSON_THROW_ON_ERROR));
    }
}
