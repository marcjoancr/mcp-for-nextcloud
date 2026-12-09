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
    private Closure $lockWorkspace;

    /** @param (Closure(IDBConnection,int):void)|null $lockWorkspace */
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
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
        foreach ($this->native->attachments()->listForTransaction($transactionId, $uid) as $attachment) {
            if (($attachment['sourceFileId'] ?? null) === $file['fileId']) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
        }
        return [
            'target' => [
                'workspaceId' => $workspaceId,
                'workspaceName' => $workspace['name'],
                'workspaceKey' => self::workspaceKey($workspace),
                'transactionId' => $transactionId,
                'transactionTitle' => $transaction['title'],
                'transactionVersion' => (int)$transaction['version'],
                'transactionKey' => self::transactionKey($transaction),
            ],
            'after' => ['receipt' => $file],
        ];
    }

    public function apply(array $state, string $uid): array {
        $target = $state['target'];
        $receipt = $state['after']['receipt'];
        $attachment = $this->link($target['transactionId'], $receipt['fileId'], $receipt['etag'], $uid);
        $receipt['id'] = $attachment['id'];
        unset($receipt['etag']);
        return ['workspaceId' => $target['workspaceId'], 'transactionId' => $target['transactionId'], 'receipt' => $receipt];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        foreach (['workspaceId' => 'workspace_id', 'transactionId' => 'transaction_id', 'fileId' => 'receipt_file_id'] as $argument => $ref) {
            if (isset($refs['budgetcheck_' . $ref]) && $refs['budgetcheck_' . $ref] !== $arguments[$argument]) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
        $this->workspace($arguments['workspaceId'], $uid);
        $this->transaction($arguments['workspaceId'], $arguments['transactionId']);
        $this->file($uid, $arguments['fileId']);
        if ($refs !== []) {
            foreach ($this->native->attachments()->listForTransaction($arguments['transactionId'], $uid) as $attachment) {
                if (($attachment['sourceFileId'] ?? null) === $arguments['fileId']
                    && ($refs['budgetcheck_receipt_id'] ?? $attachment['id']) === $attachment['id']) {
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
            'budgetcheck_receipt_id' => $result['receipt']['id'],
        ];
    }

    /** @param list<int> $transactionIds @return array<int,list<array>> */
    public function readVisible(int $workspaceId, array $transactionIds, string $uid): array {
        $this->access->workspace($workspaceId, $uid);
        $this->files->refreshScope();
        $visible = [];
        $files = [];
        foreach ($transactionIds as $transactionId) {
            try {
                $attachments = $this->native->attachments()->listForTransaction($transactionId, $uid);
            } catch (\Throwable $failure) {
                if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                    continue;
                }
                throw $failure;
            }
            foreach ($attachments as $attachment) {
                $sourceId = $attachment['sourceFileId'] ?? null;
                if ($sourceId !== null) {
                    if (!array_key_exists($sourceId, $files)) {
                        $files[$sourceId] = $this->files->find($uid, $sourceId);
                    }
                    if ($files[$sourceId] === null) {
                        continue;
                    }
                    $file = $files[$sourceId];
                    unset($file['etag']);
                    $visible[$transactionId][] = ['id' => $attachment['id']] + $file;
                    continue;
                }
                $visible[$transactionId][] = [
                    'id' => $attachment['id'],
                    'name' => $attachment['fileName'],
                    'mimeType' => $attachment['mimeType'],
                    'size' => $attachment['fileSize'],
                    'createdAt' => $attachment['createdAt'],
                    'url' => $attachment['downloadUrl'],
                ];
            }
        }
        return $visible;
    }

    /** Recheck a legacy identity and file under the original actor's current authorization. */
    public function rehearseLegacyReference(int $workspaceId, string $workspaceKey, array $row, bool $apply): array {
        $uid = $row['linked_by'];
        $transactionId = (int)$row['transaction_id'];
        $fileId = (int)$row['file_id'];
        $workspace = $this->workspace($workspaceId, $uid);
        if ($apply) {
            ($this->lockWorkspace)($this->db, $workspaceId);
            $workspace = $this->workspace($workspaceId, $uid);
        }
        $transaction = $this->transaction($workspaceId, $transactionId);
        $expectedEtag = $row['file_etag'];
        if (!hash_equals($workspaceKey, self::workspaceKey($workspace))
            || !hash_equals($row['transaction_key'], self::transactionKey($transaction))
            || !$this->native->attachments()->canReferenceExistingFile($uid, $fileId, $expectedEtag)
            || !$workspace['isActive'] || $workspace['isClosed']
            || $this->native->snapshots()->isMonthClosed($workspaceId, substr($transaction['booking_date'], 0, 7))) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return $apply ? $this->link($transactionId, $fileId, $expectedEtag, $uid) : [];
    }

    private function link(int $transactionId, int $fileId, string $etag, string $uid): array {
        try {
            return $this->native->attachments()->linkExistingFile($transactionId, $uid, $fileId, $etag);
        } catch (\InvalidArgumentException $failure) {
            throw new ToolFailure($failure->getMessage());
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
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

    public static function workspaceKey(array $workspace): string {
        return hash('sha256', json_encode([$workspace['id'], $workspace['createdBy'], $workspace['createdAt']], JSON_THROW_ON_ERROR));
    }

    private static function transactionKey(array $transaction): string {
        return hash('sha256', json_encode([(int)$transaction['id'], $transaction['created_by'], $transaction['created_at']], JSON_THROW_ON_ERROR));
    }
}
