<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Import;

use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\StatementSourceFile;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTransactions;
use OCA\Mcp\Modules\Check\Import\BatchImportParser;
use OCA\Mcp\Modules\Check\Import\BatchImportPlanner;
use OCP\IDBConnection;

/** Reviews and atomically imports booked transactions through the native BudgetCheck service. */
final class BudgetCheckTransactionImport {
    private const IMPORT_FIELDS = ['direction', 'bookingDate', 'amountMinor', 'title', 'notes', 'categoryId', 'externalRef'];
    private const CORRECTION_FIELDS = ['transactionId', 'version', 'externalRef', 'direction', 'bookingDate', 'amountMinor', 'title', 'notes', 'categoryId'];
    private const IMPORT_REQUIRED = ['direction', 'bookingDate', 'amountMinor', 'title', 'categoryId', 'externalRef'];
    private const CORRECTION_REQUIRED = ['transactionId', 'version', 'externalRef'];

    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private StatementSourceFile $source,
        private BatchImportParser $parser,
        private BatchImportPlanner $planner,
        private BudgetCheckTransactions $transactions,
        private IDBConnection $db,
    ) {}

    public function nativeStatus(): string {
        try {
            $transactions = $this->native->transactions();
            if (!method_exists($transactions, 'findByExternalRefForWorkspace')
                || !method_exists($transactions, 'validateCreatePayload') || !method_exists($transactions, 'create')
                || !method_exists($transactions, 'loadForWorkspace') || !method_exists($transactions, 'update')) {
                return 'native_extension_required';
            }
        } catch (\Throwable) {
            return 'native_extension_required';
        }
        $lockClass = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
        return method_exists($lockClass, 'acquire') ? 'available' : 'native_extension_required';
    }

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->workspace($workspaceId, $uid);
        if ($lock) {
            if (!$this->db->inTransaction()) {
                throw new \LogicException('Import workspace lock requires the local write transaction.');
            }
            $lockClass = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            if (!method_exists($lockClass, 'acquire')) {
                throw new BeforeEffectFailure('The native workspace lock is unavailable.');
            }
            $lockClass::acquire($this->db, $workspaceId);
            $workspace = $this->access->workspace($workspaceId, $uid);
        }
        $correction = ($arguments['mode'] ?? 'import') === 'correct';
        if (!in_array($arguments['mode'] ?? 'import', ['import', 'correct'], true)) {
            throw new \InvalidArgumentException('mode must be import or correct.');
        }
        if ($this->nativeStatus() !== 'available') {
            throw new \InvalidArgumentException('This BudgetCheck version does not support safe CSV and JSON imports.');
        }
        $mapping = array_column($arguments['mapping'], 'target', 'source');
        if (count($mapping) !== count($arguments['mapping'])) {
            throw new \InvalidArgumentException('Each source field may only be mapped once.');
        }
        $required = $correction ? self::CORRECTION_REQUIRED : self::IMPORT_REQUIRED;
        foreach ($required as $field) {
            if (!in_array($field, array_values($mapping), true)) {
                throw new \InvalidArgumentException('Mapping must include '.$field.'.');
            }
        }
        if ($correction && array_intersect(['direction', 'bookingDate', 'amountMinor', 'title', 'notes', 'categoryId'], array_values($mapping)) === []) {
            throw new \InvalidArgumentException('A correction must map at least one transaction field in addition to its identity.');
        }
        $file = $this->source->resolve($uid, (int)$arguments['fileId']);
        $bytes = $this->source->read($file);
        $parsed = $this->parser->parse($bytes, $arguments['format'], $mapping, $correction ? self::CORRECTION_FIELDS : self::IMPORT_FIELDS);
        if (($workspace['isClosed'] ?? false) === true) {
            throw new \InvalidArgumentException('Reopen the workspace in BudgetCheck before importing.');
        }
        $seen = [];
        $review = $this->planner->review(
            $parsed,
            function (array $row) use ($workspaceId, $uid, $correction, &$seen): array {
                if ($correction) {
                    return $this->validateCorrection($row, $workspaceId, $uid, $seen);
                }
                $rowArguments = $this->normaliseRow($row, $workspaceId);
                $reference = $rowArguments['externalRef'];
                if (isset($seen[$reference])) {
                    throw new \InvalidArgumentException('This externalRef is already used by another row in the source.');
                }
                $seen[$reference] = true;
                try {
                    $validated = $this->transactions->snapshot($rowArguments, $uid, false)['after'];
                } catch (ToolFailure $failure) {
                    throw new \InvalidArgumentException($failure->getMessage(), 0, $failure);
                }
                if ($this->native->snapshots()->isMonthClosed($workspaceId, substr($validated['bookingDate'], 0, 7))) {
                    throw new \InvalidArgumentException('The booking month is closed in BudgetCheck.');
                }
                return $validated + ['externalRef' => $reference];
            },
            fn (array $row): ?array => $correction ? null : $this->findExisting($workspaceId, $uid, $row),
        );
        return [
            'workspaceId' => $workspaceId,
            'file' => ['fileId' => $file->getId(), 'name' => $file->getName(), 'sha256' => $parsed['sourceSha256']],
            'mapping' => $mapping,
            'mode' => $correction ? 'correct' : 'import',
            'review' => $review,
        ];
    }

    public function apply(array $state, string $uid): array {
        $review = $state['review'];
        if (!$review['ready']) {
            throw new \InvalidArgumentException('Resolve every invalid row and conflict before importing.');
        }
        $bytes = $this->source->read($this->source->resolve($uid, (int)$state['file']['fileId']));
        if (!hash_equals((string)$state['file']['sha256'], hash('sha256', $bytes))) {
            throw new BeforeEffectFailure('The source file changed after review. Preview the import again.');
        }
        $created = [];
        foreach ($review['rows'] as $entry) {
            $payload = $entry['nativePayload'];
            if ($state['mode'] === 'correct') {
                try {
                    $result = $this->transactions->applyUpdate($payload, $uid);
                } catch (\Throwable $failure) {
                    if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                        throw new ToolFailure(ToolFailure::CONFLICT);
                    }
                    throw $failure;
                }
                $created[] = ['transactionId' => (int)$result['transactionId'], 'externalRef' => (string)$payload['before']['externalRef'], 'updated' => true];
                continue;
            }
            $workspace = $this->access->workspace((int)$state['workspaceId'], $uid);
            $category = $this->native->categories()->loadForWorkspace((int)$payload['categoryId'], (int)$state['workspaceId']);
            if (!is_array($category) || !is_array($workspace)) {
                throw new BeforeEffectFailure('BudgetCheck references changed. Review the import again.');
            }
            try {
                $transaction = $this->native->transactions()->create(
                    (int)$state['workspaceId'], $uid, [
                        'direction' => $payload['direction'], 'categoryId' => $payload['categoryId'],
                        'bookingDate' => $payload['bookingDate'], 'amountMinor' => $payload['amountMinor'],
                        'title' => $payload['title'], 'notes' => $payload['notes'], 'externalRef' => $payload['externalRef'],
                    ], $workspace, $category,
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
            $created[] = [
                'transactionId' => (int)$transaction['id'], 'externalRef' => (string)$payload['externalRef'],
                'bookingDate' => (string)$transaction['bookingDate'], 'amountMinor' => (int)$payload['amountMinor'],
            ];
        }
        return ['workspaceId' => (int)$state['workspaceId'], 'mode' => $state['mode'], 'processed' => count($created), 'transactions' => $created];
    }

    public function authorize(array $arguments, string $uid, array $references): void {
        $workspaceId = (int)$arguments['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        foreach ($references as $key => $id) {
            if (!preg_match('/^budgetcheck_transaction_[0-9]+$/D', (string)$key) || !is_int($id) || $id < 1
                || $this->native->transactions()->loadForWorkspace($id, $workspaceId) === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public static function references(array $result): array {
        $references = [];
        foreach ($result['transactions'] ?? [] as $index => $transaction) {
            $references['budgetcheck_transaction_'.$index] = (int)$transaction['transactionId'];
        }
        return $references;
    }

    private function findExisting(int $workspaceId, string $uid, array $row): ?array {
        $service = $this->native->transactions();
        if (!method_exists($service, 'findByExternalRefForWorkspace')) {
            throw new \InvalidArgumentException('This BudgetCheck version cannot check external references across the complete workspace.');
        }
        $matches = $service->findByExternalRefForWorkspace($workspaceId, $uid, $row['externalRef']);
        if (!is_array($matches) || !array_is_list($matches)) {
            throw new \LogicException('The native external reference search returned an invalid response.');
        }
        if ($matches === []) {
            return null;
        }
        return array_map(static function (array $match): array {
            $amount = $match['amount'] ?? null;
            return [
                'transactionId' => (int)$match['id'], 'externalRef' => (string)($match['externalRef'] ?? $match['external_ref'] ?? ''),
                'title' => (string)$match['title'], 'bookingDate' => (string)($match['bookingDate'] ?? $match['booking_date'] ?? ''),
                'amountMinor' => (int)($match['amountMinor'] ?? $match['amount_minor'] ?? (is_array($amount) ? ($amount['minor'] ?? 0) : 0)),
                'isPlanned' => (bool)($match['isPlanned'] ?? false),
                'isDeleted' => (bool)($match['isDeleted'] ?? false),
            ];
        }, array_slice($matches, 0, 2));
    }

    private function normaliseRow(array $row, int $workspaceId): array {
        foreach (['amountMinor', 'categoryId'] as $integer) {
            if (is_string($row[$integer]) && preg_match('/^[1-9][0-9]{0,12}$/D', $row[$integer])) {
                $row[$integer] = (int)$row[$integer];
            }
            if (!is_int($row[$integer]) || $row[$integer] < 1) {
                throw new \InvalidArgumentException($integer.' must be a positive integer in the source currency units.');
            }
        }
        if (!in_array($row['direction'], ['income', 'expense'], true)) {
            throw new \InvalidArgumentException('direction must be income or expense.');
        }
        if (!is_string($row['bookingDate']) || !is_string($row['title']) || trim($row['title']) === '') {
            throw new \InvalidArgumentException('bookingDate and title must be non-empty text.');
        }
        $reference = is_string($row['externalRef']) ? trim($row['externalRef']) : '';
        if ($reference === '' || mb_strlen($reference) > 128) {
            throw new \InvalidArgumentException('externalRef must contain 1 to 128 characters and stay stable across retries.');
        }
        if (isset($row['notes']) && !is_string($row['notes'])) {
            throw new \InvalidArgumentException('notes must be text.');
        }
        $row['externalRef'] = $reference;
        $row['workspaceId'] = $workspaceId;
        return $row;
    }

    private function validateCorrection(array $row, int $workspaceId, string $uid, array &$seen): array {
        foreach (['transactionId', 'version'] as $field) {
            if (is_string($row[$field]) && preg_match('/^[1-9][0-9]{0,12}$/D', $row[$field])) {
                $row[$field] = (int)$row[$field];
            }
            if (!is_int($row[$field]) || $row[$field] < 1) {
                throw new \InvalidArgumentException($field.' must be a positive expected native revision.');
            }
        }
        $transactionId = $row['transactionId'];
        if (isset($seen[$transactionId])) {
            throw new \InvalidArgumentException('A transaction may be corrected only once per import.');
        }
        $seen[$transactionId] = true;
        $reference = is_string($row['externalRef']) ? trim($row['externalRef']) : '';
        if ($reference === '' || mb_strlen($reference) > 128) {
            throw new \InvalidArgumentException('externalRef must contain 1 to 128 characters.');
        }
        $existing = $this->native->transactions()->loadForWorkspace($transactionId, $workspaceId);
        if (!is_array($existing) || !empty($existing['is_planned']) || ($existing['deleted_at'] ?? null) !== null
            || (string)($existing['external_ref'] ?? '') !== $reference) {
            throw new \InvalidArgumentException('transactionId and externalRef must identify an accessible booked transaction.');
        }
        $changes = array_intersect_key($row, array_fill_keys(['direction', 'bookingDate', 'amountMinor', 'title', 'notes', 'categoryId'], true));
        if ($changes === []) {
            throw new \InvalidArgumentException('Map at least one transaction field to correct.');
        }
        foreach (['amountMinor', 'categoryId'] as $integer) {
            if (isset($changes[$integer]) && is_string($changes[$integer]) && preg_match('/^[1-9][0-9]{0,12}$/D', $changes[$integer])) {
                $changes[$integer] = (int)$changes[$integer];
            }
        }
        $updateArgs = ['workspaceId' => $workspaceId, 'transactionId' => $transactionId, 'version' => $row['version']] + $changes;
        try {
            $diff = $this->transactions->snapshotUpdate($updateArgs, $uid, false);
        } catch (ToolFailure $failure) {
            throw new \InvalidArgumentException($failure->getMessage(), 0, $failure);
        }
        $diff['before']['externalRef'] = $reference;
        return $diff;
    }
}
