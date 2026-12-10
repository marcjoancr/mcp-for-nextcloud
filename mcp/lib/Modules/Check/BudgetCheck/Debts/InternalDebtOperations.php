<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Debts;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckDebtAccess;
use OCP\IDBConnection;

/** MCP adapter for BudgetCheck's native internal debt domain. */
final class InternalDebtOperations {
    private Closure $workspaceLock;
    private BudgetCheckDebtMigration $migration;

    /** @param null|Closure(IDBConnection, int):void $workspaceLock */
    public function __construct(
        private BudgetCheckDebtAccess $access,
        private InternalDebtStore $legacy,
        private IDBConnection $db,
        ?Closure $workspaceLock = null,
    ) {
        $this->migration = new BudgetCheckDebtMigration($legacy, $access);
        $this->workspaceLock = $workspaceLock ?? static function (IDBConnection $db, int $workspaceId): void {
            $rowLock = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $rowLock::acquire($db, $workspaceId);
        };
    }

    public function list(array $arguments, string $uid): array {
        $workspace = $this->access->readWorkspace($arguments['workspaceId'], $uid);
        if ($workspace['canManage']) {
            $this->assertLegacyImported($workspace, $uid);
        }
        $page = $this->native()->listForWorkspace($workspace['id'], $uid, $arguments['status'] ?? null,
            $arguments['afterId'] ?? 0, $arguments['limit'] ?? 30);
        return ['debts' => $page['items'], 'nextAfterId' => $page['nextAfterId']];
    }

    public function read(array $arguments, string $uid): array {
        $workspace = $this->access->readWorkspace($arguments['workspaceId'], $uid);
        if ($workspace['canManage']) {
            $this->assertLegacyImported($workspace, $uid);
        }
        return $this->readNative($workspace['id'], $arguments['debtId'], $uid,
            $arguments['afterId'] ?? 0, $arguments['limit'] ?? 30);
    }

    public function balanceAsOf(array $arguments, string $uid): array {
        $workspace = $this->access->readWorkspace($arguments['workspaceId'], $uid);
        if ($workspace['canManage']) {
            $this->assertLegacyImported($workspace, $uid);
        }
        try {
            return $this->native()->balanceAsOf(
                $workspace['id'], $uid, $arguments['participantId'] ?? $uid, $arguments['throughDate'],
                $arguments['counterpartyId'] ?? null, $arguments['afterId'] ?? 0, $arguments['limit'] ?? 30,
            );
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    public function createSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $this->assertLegacyImported($workspace, $uid);
        $plan = $this->native()->prepareCreate($workspace['id'], $uid, $arguments);
        return ['target' => $this->planTarget($workspace), 'after' => $plan['after']];
    }

    public function create(array $state, string $uid): array {
        $debt = $this->native()->createForWorkspace($state['target']['id'], $uid, $state['after']);
        return ['debt' => $debt];
    }

    public function settlementSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $this->assertLegacyImported($workspace, $uid);
        $plan = $this->native()->prepareSettlement($workspace['id'], $arguments['debtId'], $uid,
            $arguments['amountMinor'], $arguments['paidOn'], $arguments['settlementType'] ?? 'payment', $arguments['concept'] ?? null);
        return ['target' => $this->planTarget($workspace), 'before' => $plan['before'], 'after' => $plan['after']];
    }

    public function settle(array $state, string $uid): array {
        $debt = $state['before'];
        return $this->native()->settleForWorkspace($state['target']['id'], $debt['id'], $uid,
            $state['after']['amountMinor'], $state['after']['paidOn'], $state['after']['settlementType'], $state['after']['concept']);
    }

    public function reversalSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $this->assertLegacyImported($workspace, $uid);
        $plan = $this->native()->prepareReversal($workspace['id'], $arguments['debtId'], $arguments['settlementId'],
            $uid, $arguments['reason']);
        return ['target' => $this->planTarget($workspace), 'before' => $plan['before'],
            'settlement' => $plan['settlement'], 'after' => $plan['after']];
    }

    public function reverse(array $state, string $uid): array {
        return $this->native()->reverseSettlementForWorkspace($state['target']['id'], $state['before']['id'],
            $state['settlement']['id'], $uid, $state['after']['reason']);
    }

    public function cancellationSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $this->assertLegacyImported($workspace, $uid);
        $plan = $this->native()->prepareCancellation($workspace['id'], $arguments['debtId'], $uid, $arguments['reason']);
        return ['target' => $this->planTarget($workspace), 'before' => $plan['before'], 'after' => $plan['after']];
    }

    public function cancel(array $state, string $uid): array {
        $debt = $this->native()->cancelForWorkspace($state['target']['id'], $state['before']['id'], $uid, $state['after']['reason']);
        return ['debt' => $debt];
    }

    public function authorize(array $arguments, string $uid, array $references): void {
        if (isset($references['budgetcheck_debt_id']) && !isset($references['budgetcheck_native_debt_id'])) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        if (!isset($references['budgetcheck_native_debt_id']) && !isset($references['budgetcheck_debt_id']) && !isset($arguments['debtId'])) {
            $this->scopedWorkspace($arguments['workspaceId'], $uid);
            return;
        }
        $workspace = $this->scopedWorkspace($arguments['workspaceId'], $uid);
        $this->assertLegacyImported($workspace, $uid);
        $this->native()->readForWorkspace($workspace['id'],
            $references['budgetcheck_native_debt_id'] ?? $arguments['debtId'], $uid, 0, 1);
    }

    public static function references(array $result): array {
        return ['budgetcheck_native_debt_id' => $result['debt']['id']];
    }

    private function writeWorkspace(int $id, string $uid, bool $lock): array {
        $workspace = $this->scopedWorkspace($id, $uid, true);
        if (!$lock) {
            return $workspace;
        }
        try {
            ($this->workspaceLock)($this->db, $id);
        } catch (\InvalidArgumentException) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $this->scopedWorkspace($id, $uid, true);
    }

    private function scopedWorkspace(int $id, string $uid, bool $write = false): array {
        return $this->access->workspace($id, $uid, $write);
    }

    private function readNative(int $workspaceId, int $debtId, string $uid, int $afterId, int $limit): array {
        try {
            return $this->native()->readForWorkspace($workspaceId, $debtId, $uid, $afterId, $limit);
        } catch (\Throwable $error) {
            if (is_a($error, 'OCA\BudgetCheck\Exception\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $error;
        }
    }

    private function native(): object {
        return $this->access->nativeDebts();
    }

    private function assertLegacyImported(array $workspace, string $uid): void {
        $this->migration->assertWorkspaceReady($workspace['id'], $uid);
    }

    private function planTarget(array $workspace): array {
        return [
            'id' => (int)$workspace['id'],
            'name' => (string)$workspace['name'],
            'currency' => (string)$workspace['currencyCode'],
            'decimals' => (int)$workspace['currencyDecimals'],
        ];
    }
}
