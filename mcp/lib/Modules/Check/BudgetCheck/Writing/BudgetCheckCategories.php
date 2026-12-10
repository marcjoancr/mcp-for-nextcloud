<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

final class BudgetCheckCategories {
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

    private function category(array $arguments, string $uid, bool $lock = false): array {
        $workspaceId = $arguments['workspaceId'];
        $this->access->managerWorkspace($workspaceId, $uid);
        if ($lock) {
            ($this->lockWorkspace)($this->db, $workspaceId);
            $this->access->managerWorkspace($workspaceId, $uid);
        }
        $category = $this->native->categories()->loadForWorkspace($arguments['categoryId'], $workspaceId);
        if ($category === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $category;
    }

    public function updateSnapshot(array $arguments, string $uid, bool $lock): array {
        $category = $this->category($arguments, $uid, $lock);
        $after = array_intersect_key($arguments, array_fill_keys(['name', 'groupKey', 'isSpecial', 'isSavingsTransfer', 'taxHandlingMode'], true));
        if ($after === []) {
            throw new \InvalidArgumentException('At least one category setting is required.');
        }
        if (isset($after['name'])) {
            $after['name'] = trim($after['name']);
            if ($after['name'] === '') {
                throw new \InvalidArgumentException('Category name is required.');
            }
        }
        return [
            'target' => ['workspaceId' => $category['workspaceId'], 'categoryId' => $category['id'], 'name' => $category['name']],
            'revision' => $category['updatedAt'] ?? null,
            'before' => array_intersect_key($category, $after + ['isActive' => true]),
            'after' => $after,
        ];
    }

    public function deactivateSnapshot(array $arguments, string $uid, bool $lock): array {
        $category = $this->category($arguments, $uid, $lock);
        if ($category['groupKey'] === '_bc_internal_uncategorized') {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return [
            'target' => ['workspaceId' => $category['workspaceId'], 'categoryId' => $category['id'], 'name' => $category['name']],
            'revision' => $category['updatedAt'] ?? null,
            'before' => ['isActive' => $category['isActive']],
            'after' => ['isActive' => false],
            'effects' => 'BudgetCheck keeps booked movements, pauses linked recurring rules, and retires their planned movements.',
        ];
    }

    public function update(array $state, string $uid): array {
        return ['category' => $this->native->categories()->update($state['target']['categoryId'], $uid, $state['after'])];
    }

    public function deactivate(array $state, string $uid): array {
        return ['category' => $this->native->categories()->deactivate($state['target']['categoryId'], $uid)];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        if (($refs['budgetcheck_workspace_id'] ?? $arguments['workspaceId']) !== $arguments['workspaceId']
            || ($refs['budgetcheck_category_id'] ?? $arguments['categoryId']) !== $arguments['categoryId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->category($arguments, $uid);
    }

    public function references(array $result): array {
        return ['budgetcheck_workspace_id' => $result['category']['workspaceId'], 'budgetcheck_category_id' => $result['category']['id']];
    }
}
