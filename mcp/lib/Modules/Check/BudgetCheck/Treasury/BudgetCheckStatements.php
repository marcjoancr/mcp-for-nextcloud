<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Treasury;

use Closure;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

final class BudgetCheckStatements {
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private StatementSourceFile $source,
        private IDBConnection $db,
    ) {}

    public function listImports(array $arguments, string $uid): array {
        $workspaceId = $arguments['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        return self::nativeResult(fn (): array => $this->native->statements()->listImportsForAccount(
            $workspaceId, $uid, $arguments['accountId'], $arguments['afterId'] ?? 0, $arguments['limit'] ?? 25,
        ));
    }

    public function rows(array $arguments, string $uid): array {
        $workspaceId = $arguments['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        return self::nativeResult(fn (): array => $this->native->statements()->previewReconciliation(
            $workspaceId, $uid, $arguments['importId'], $arguments['afterId'] ?? 0, $arguments['limit'] ?? 50,
        ));
    }

    public function importSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = $arguments['workspaceId'];
        $this->access->managerWorkspace($workspaceId, $uid);
        $file = $this->source->resolve($uid, $arguments['fileId']);
        $bytes = $this->source->read($file);
        $this->lockWorkspace($workspaceId, $uid, $lock);
        $closing = $arguments['closingBalance'] ?? null;
        $preview = self::nativeResult(fn (): array => $this->native->statements()->previewImport(
            $workspaceId, $uid, $arguments['accountId'], $bytes, $arguments['mapping'], $closing,
        ));
        return [
            'workspaceId' => $workspaceId, 'accountId' => $arguments['accountId'],
            'file' => ['id' => $arguments['fileId'], 'name' => $file->getName(), 'sha256' => hash('sha256', $bytes)],
            'mapping' => $arguments['mapping'], 'closingBalance' => $closing, 'statement' => $preview,
        ];
    }

    public function applyImport(array $state, string $uid): array {
        $bytes = $this->source->read($this->source->resolve($uid, $state['file']['id']));
        if (!hash_equals($state['file']['sha256'], hash('sha256', $bytes))) {
            throw new BeforeEffectFailure('The source file changed after review. Preview the statement again.');
        }
        $result = self::nativeResult(fn (): array => $this->native->statements()->importCsv(
            $state['workspaceId'], $uid, $state['accountId'], $bytes, $state['mapping'], $state['statement']['previewHash'], $state['closingBalance'],
        ));
        return ['workspaceId' => $state['workspaceId'], 'accountId' => $state['accountId']] + $result;
    }

    public function reconciliationSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = $arguments['workspaceId'];
        $this->lockWorkspace($workspaceId, $uid, $lock);
        $preview = $this->rows($arguments, $uid);
        $choices = array_column($preview['rows'], null, 'id');
        $selected = [];
        $reviewed = [];
        foreach ($arguments['selections'] as $entry) {
            $rowId = $entry['rowId'];
            $eventId = $entry['eventId'];
            $row = $choices[$rowId] ?? null;
            if ($row === null || isset($selected[$rowId]) || in_array($eventId, $selected, true)) {
                throw new BeforeEffectFailure('Select unique statement rows and cash events from the current page.');
            }
            $candidateIds = $row['candidateEventIds'];
            if (!in_array($eventId, $candidateIds, true) && ($row['reconciledEventId'] ?? null) !== $eventId) {
                throw new BeforeEffectFailure('The selected cash event is no longer a match for the statement row.');
            }
            $selected[$rowId] = $eventId;
            $reviewed[] = [
                'rowId' => $rowId, 'eventId' => $eventId, 'rowPreviewHash' => $row['rowPreviewHash'],
                'bookedOn' => $row['bookedOn'], 'description' => $row['description'], 'amountMinor' => $row['signedAmountMinor'],
            ];
        }
        return ['workspaceId' => $workspaceId, 'importId' => $arguments['importId'], 'accountId' => $preview['accountId'], 'matches' => $reviewed];
    }

    public function applyReconciliation(array $state, string $uid): array {
        $result = self::nativeResult(fn (): array => $this->native->statements()->confirmReconciliation(
            $state['workspaceId'], $uid, $state['importId'],
            array_column($state['matches'], 'eventId', 'rowId'), array_column($state['matches'], 'rowPreviewHash', 'rowId'),
        ));
        return ['workspaceId' => $state['workspaceId'], 'accountId' => $state['accountId'], 'importId' => $state['importId']] + $result;
    }

    public function chainSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = $arguments['workspaceId'];
        $this->lockWorkspace($workspaceId, $uid, $lock);
        try {
            return self::nativeResult(fn (): array => $this->native->statements()->previewConsecutiveStatementLink(
                $workspaceId, $uid, $arguments['priorImportId'], $arguments['currentImportId'],
            ));
        } catch (\InvalidArgumentException $failure) {
            throw new BeforeEffectFailure($failure->getMessage());
        }
    }

    public function applyChain(array $state, string $uid): array {
        try {
            $result = self::nativeResult(fn (): array => $this->native->statements()->linkConsecutiveStatements(
                $state['workspaceId'], $uid, $state['prior']['importId'], $state['current']['importId'], $state['previewHash'],
            ));
        } catch (\InvalidArgumentException $failure) {
            throw new BeforeEffectFailure($failure->getMessage());
        }
        return $result + ['workspaceId' => $state['workspaceId'], 'accountId' => $state['accountId']];
    }

    public function authorizeChain(array $arguments, string $uid, array $references): void {
        $workspaceId = $arguments['workspaceId'];
        $this->authorizeWorkspace($workspaceId, $uid, $references);
        $accountId = $references['budgetcheck_treasury_account_id'] ?? null;
        $this->authorizeNativeImport($workspaceId, $arguments['priorImportId'], $uid, $accountId);
        $this->authorizeNativeImport($workspaceId, $arguments['currentImportId'], $uid, $accountId);
        if (isset($references['budgetcheck_statement_chain_id'])) {
            try {
                $chain = self::nativeResult(fn (): array => $this->native->statements()->readStatementChainForWorkspace(
                    $workspaceId, $uid, $references['budgetcheck_statement_chain_id'],
                ));
            } catch (\InvalidArgumentException) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if ($chain['priorImportId'] !== $arguments['priorImportId'] || $chain['currentImportId'] !== $arguments['currentImportId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public static function chainReferences(array $result): array {
        return [
            'budgetcheck_workspace_id' => $result['workspaceId'],
            'budgetcheck_treasury_account_id' => $result['accountId'],
            'budgetcheck_statement_chain_id' => $result['chainId'],
        ];
    }

    public function authorizeImport(array $arguments, string $uid, array $references): void {
        $this->authorizeWorkspace($arguments['workspaceId'], $uid, $references);
        $this->source->resolve($uid, $arguments['fileId']);
        if (isset($references['budgetcheck_statement_import_id'])) {
            $this->authorizeNativeImport($arguments['workspaceId'], $references['budgetcheck_statement_import_id'], $uid, $arguments['accountId']);
        }
    }

    public function authorizeReconciliation(array $arguments, string $uid, array $references): void {
        $workspaceId = $arguments['workspaceId'];
        $this->authorizeWorkspace($workspaceId, $uid, $references);
        if (($references['budgetcheck_statement_import_id'] ?? $arguments['importId']) !== $arguments['importId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->authorizeNativeImport($workspaceId, $arguments['importId'], $uid, $references['budgetcheck_treasury_account_id'] ?? null);
    }

    public static function references(array $result): array {
        return [
            'budgetcheck_workspace_id' => $result['workspaceId'],
            'budgetcheck_treasury_account_id' => $result['accountId'],
            'budgetcheck_statement_import_id' => $result['importId'],
        ];
    }

    private function authorizeWorkspace(int $workspaceId, string $uid, array $references): void {
        if (($references['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
    }

    private function authorizeNativeImport(int $workspaceId, int $importId, string $uid, ?int $accountId): void {
        $current = self::nativeResult(fn (): array => $this->native->statements()->readImportForWorkspace($workspaceId, $uid, $importId));
        if ($accountId !== null && $current['accountId'] !== $accountId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    private function lockWorkspace(int $workspaceId, string $uid, bool $lock): void {
        if ($lock) {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($this->db, $workspaceId);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
    }

    /** @param Closure():array $effect */
    private static function nativeResult(Closure $effect): array {
        try {
            return $effect();
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                throw new ToolFailure($failure->getMessage());
            }
            throw $failure;
        }
    }
}
