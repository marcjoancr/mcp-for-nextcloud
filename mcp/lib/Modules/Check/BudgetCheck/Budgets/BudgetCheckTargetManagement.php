<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Budgets;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

final class BudgetCheckTargetManagement {
    private Closure $lockWorkspace;

    /** @param null|Closure(IDBConnection, int):void $lockWorkspace */
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private IDBConnection $db,
        ?Closure $lockWorkspace = null,
    ) {
        $this->lockWorkspace = $lockWorkspace ?? static function (IDBConnection $db, int $workspaceId): void {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($db, $workspaceId);
        };
    }

    private function month(array $arguments): ?string {
        $month = $arguments['yearMonth'] ?? null;
        if ($month !== null && preg_match('/^[0-9]{4}-(0[1-9]|1[0-2])$/D', $month) !== 1) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM month.');
        }
        return $month;
    }

    private function rows(array $workspace, string $uid, ?string $month): array {
        if ($workspace['type'] !== 'household') {
            throw new \InvalidArgumentException('Budget targets require a household workspace.');
        }
        $budgets = $this->native->budgets();
        return $month === null
            ? $budgets->listDefaults($workspace['id'], $uid, $workspace['currencyCode'])
            : $budgets->listForMonth($workspace['id'], $uid, $month, $workspace['currencyCode']);
    }

    public function read(array $arguments, string $uid): array {
        $workspace = $this->access->workspace($arguments['workspaceId'], $uid);
        $month = $this->month($arguments);
        return [
            'workspaceId' => $workspace['id'],
            'yearMonth' => $month,
            'currencyCode' => $workspace['currencyCode'],
            'targets' => $this->rows($workspace, $uid, $month),
        ];
    }

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $id = $arguments['workspaceId'];
        $workspace = $this->authorizeWorkspace($id, $uid);
        if ($lock) {
            ($this->lockWorkspace)($this->db, $id);
            $workspace = $this->authorizeWorkspace($id, $uid);
        }
        $month = $this->month($arguments);
        if ($month !== null && $this->native->snapshots()->isMonthClosed($id, $month)) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $current = array_column($this->rows($workspace, $uid, $month), null, 'categoryId');
        $copy = ($arguments['copyDefaults'] ?? false) === true;
        $changes = [];
        if ($copy) {
            if ($month === null || isset($arguments['targets'])) {
                throw new \InvalidArgumentException('Copy defaults to an explicit month without supplying replacement rows.');
            }
            $rows = [];
            foreach ($this->rows($workspace, $uid, null) as $default) {
                if (($arguments['replaceExisting'] ?? false) === true || !isset($current[$default['categoryId']])) {
                    $rows[] = ['categoryId' => $default['categoryId'], 'plannedMinor' => $default['planned']['minor']];
                }
            }
        } else {
            if (empty($arguments['targets']) || array_key_exists('replaceExisting', $arguments)) {
                throw new \InvalidArgumentException('Supply target rows, or select copyDefaults.');
            }
            $rows = $arguments['targets'];
        }

        $seen = [];
        foreach ($rows as $row) {
            $idForCategory = $row['categoryId'];
            $key = $idForCategory ?? '';
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException('Each budget category may appear once.');
            }
            $seen[$key] = true;
            $existing = $current[$key] ?? null;
            $minor = $row['plannedMinor'];
            $name = 'Workspace-wide';
            if ($idForCategory !== null) {
                $category = $this->native->categories()->loadForWorkspace($idForCategory, $id);
                if ($category === null) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                if ($category['groupKey'] === '_bc_internal_uncategorized' || (!$category['isActive'] && $minor > 0)) {
                    if ($copy) {
                        continue;
                    }
                    throw new \InvalidArgumentException('Use an active, assignable category to set a positive amount.');
                }
                $name = $category['name'];
            } elseif ($month === null) {
                throw new \InvalidArgumentException('Default targets require a category.');
            }
            if (($existing['planned']['minor'] ?? 0) === $minor) {
                continue;
            }
            $changes[] = [
                'categoryId' => $idForCategory, 'name' => $name, 'nativeId' => $existing['id'] ?? null,
                'revision' => $existing['updatedAt'] ?? null, 'beforeMinor' => $existing['planned']['minor'] ?? null,
                'afterMinor' => $minor,
            ];
        }
        return [
            'target' => ['workspaceId' => $id, 'name' => $workspace['name'],
                'currencyCode' => $workspace['currencyCode'], 'currencyDecimals' => $workspace['currencyDecimals']],
            'yearMonth' => $month,
            'changes' => $changes,
        ];
    }

    public function apply(array $state, string $uid): array {
        $workspace = $this->authorizeWorkspace($state['target']['workspaceId'], $uid);
        $month = $state['yearMonth'];
        $rows = array_map(static fn (array $change): array => [
            'categoryId' => $change['categoryId'],
            'plannedMinor' => $change['afterMinor'],
        ], $state['changes']);
        $service = $this->native->budgets();
        if ($rows === []) {
            return ['workspaceId' => $workspace['id'], 'yearMonth' => $month, 'changes' => []];
        }
        $result = $month === null
            ? $service->bulkUpsertDefaults($workspace['id'], $uid, $rows, $workspace)
            : $service->bulkUpsert($workspace['id'], $uid, $month, $rows, $workspace);
        $result = array_column($result, null, 'categoryId');
        $confirmed = [];
        foreach ($rows as $row) {
            $after = $result[$row['categoryId'] ?? ''] ?? null;
            if (($after['planned']['minor'] ?? 0) !== $row['plannedMinor']) {
                throw new ToolFailure('BudgetCheck did not confirm the requested target. Review the native budget service and migrations.');
            }
            $confirmed[] = ['categoryId' => $row['categoryId'], 'target' => $after];
        }
        return ['workspaceId' => $workspace['id'], 'yearMonth' => $month, 'changes' => $confirmed];
    }

    private function authorizeWorkspace(int $id, string $uid): array {
        $workspace = $this->access->managerWorkspace($id, $uid);
        if (!$workspace['isActive'] || $workspace['isClosed']) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $workspace;
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $id = $arguments['workspaceId'];
        if (($refs['budgetcheck_workspace_id'] ?? $id) !== $id) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->authorizeWorkspace($id, $uid);
    }

    public function references(array $result): array {
        return ['budgetcheck_workspace_id' => $result['workspaceId']];
    }
}
