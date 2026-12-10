<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\MonthlyClose;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

final class BudgetCheckMonthlyClose {
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function snapshot(array $args, string $uid, bool $lock): array {
        $id = $args['workspaceId'];
        $this->access->managerWorkspace($id, $uid);
        if ($lock) {
            $lockClass = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $lockClass::acquire($this->db, $id);
        }
        try {
            $before = $this->native->snapshots()->reviewMonth($id, $uid, $args['yearMonth']);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\WorkspaceTypeMismatchException')) {
                throw new \InvalidArgumentException('Monthly close requires a household workspace.');
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return [
            'target' => ['workspaceId' => $id, 'yearMonth' => $args['yearMonth'], 'action' => $args['action']],
            'before' => $before,
            'after' => ['closed' => $args['action'] === 'close'],
        ];
    }

    public function apply(array $plan, string $uid): array {
        $target = $plan['target'];
        $before = $plan['before'];
        $id = $target['workspaceId'];
        $month = $target['yearMonth'];
        $native = $this->native->snapshots();
        return match ($target['action']) {
            'close' => ['snapshot' => $native->close($id, $uid, $month, $before['calcHash'])],
            'reopen' => ['snapshot' => $native->reopen($id, $uid, $month, $before['snapshotId'])],
        };
    }

    public function authorize(array $args, string $uid, array $refs): void {
        if (($refs['budgetcheck_workspace_id'] ?? $args['workspaceId']) !== $args['workspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($args['workspaceId'], $uid);
    }

    public static function references(array $record): array {
        return [
            'budgetcheck_workspace_id' => $record['snapshot']['workspaceId'],
            'budgetcheck_month_snapshot_id' => $record['snapshot']['snapshotId'],
        ];
    }
}
