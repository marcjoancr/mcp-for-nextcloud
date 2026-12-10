<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Treasury;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

final class BudgetCheckTreasury {
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function listAccounts(array $arguments, string $uid): array {
        $workspaceId = $arguments['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        return self::nativeResult(fn (): array => $this->native->treasury()->listAccountsForWorkspace(
            $workspaceId, $uid, $arguments['afterId'] ?? 0, $arguments['limit'] ?? 50,
        ));
    }

    public function readAccount(array $arguments, string $uid): array {
        $workspaceId = $arguments['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        return self::nativeResult(fn (): array => $this->native->treasury()->readAccountForWorkspace(
            $workspaceId, $arguments['accountId'], $uid,
        ));
    }

    public function listEvents(array $arguments, string $uid): array {
        $workspaceId = $arguments['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        return self::nativeResult(fn (): array => $this->native->treasury()->listAccountEventsForWorkspace(
            $workspaceId, $arguments['accountId'], $uid, $arguments['afterId'] ?? 0, $arguments['limit'] ?? 50,
        ));
    }

    public function accountSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = $arguments['workspaceId'];
        $this->lockManagerWorkspace($workspaceId, $uid, $lock);
        $account = self::nativeResult(fn (): array => $this->native->treasury()->previewAccountForWorkspace(
            $workspaceId, $uid, $arguments,
        ));
        return ['workspaceId' => $workspaceId, 'intent' => array_intersect_key($arguments, TreasurySchema::OPENING), 'treasury' => $account];
    }

    public function createAccount(array $state, string $uid): array {
        return self::nativeResult(fn (): array => $this->native->treasury()->createAccountForWorkspace(
            $state['workspaceId'], $uid, $state['intent'], $state['treasury']['previewHash'],
        ));
    }

    public function eventSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = $arguments['workspaceId'];
        $this->lockManagerWorkspace($workspaceId, $uid, $lock);
        $preview = self::nativeResult(fn (): array => $this->native->treasury()->previewCashEvent($workspaceId, $uid, $arguments));
        $intent = array_intersect_key($arguments, TreasurySchema::EVENT);
        return ['workspaceId' => $workspaceId, 'intent' => $intent, 'treasury' => $preview];
    }

    public function confirmEvent(array $state, string $uid): array {
        return self::nativeResult(fn (): array => $this->native->treasury()->confirmCashEvent(
            $state['workspaceId'], $uid, $state['intent'], $state['treasury']['previewHash'] ?? '',
        ));
    }

    public function authorizeAccount(array $arguments, string $uid, array $refs): void {
        $workspaceId = $arguments['workspaceId'];
        $this->authorizeWorkspace($workspaceId, $uid, $refs);
        if (isset($refs['budgetcheck_treasury_account_id'])) {
            $this->readAccount(['workspaceId' => $workspaceId, 'accountId' => $refs['budgetcheck_treasury_account_id']], $uid);
        }
    }

    public function authorizeEvent(array $arguments, string $uid, array $refs): void {
        $workspaceId = $arguments['workspaceId'];
        $this->authorizeWorkspace($workspaceId, $uid, $refs);
        if (isset($refs['budgetcheck_treasury_event_id'])) {
            self::nativeResult(fn (): array => $this->native->treasury()->readEventForWorkspace(
                $workspaceId, $refs['budgetcheck_treasury_event_id'], $uid,
            ));
        }
    }

    public static function accountReferences(array $result): array {
        return [
            'budgetcheck_workspace_id' => $result['account']['workspaceId'],
            'budgetcheck_treasury_account_id' => $result['account']['id'],
        ];
    }

    public static function eventReferences(array $result): array {
        return [
            'budgetcheck_workspace_id' => $result['workspaceId'],
            'budgetcheck_treasury_event_id' => $result['event']['id'],
        ];
    }

    private function authorizeWorkspace(int $workspaceId, string $uid, array $refs): void {
        if (($refs['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
    }

    private function lockManagerWorkspace(int $workspaceId, string $uid, bool $lock): void {
        $this->access->managerWorkspace($workspaceId, $uid);
        if ($lock) {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($this->db, $workspaceId);
            $this->access->managerWorkspace($workspaceId, $uid);
        }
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
