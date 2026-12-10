<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Documents;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

final class BudgetCheckCounterparties {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native, private IDBConnection $db) {}

    public function search(array $args, string $uid): array {
        $workspaceId = $args['workspaceId'];
        $this->access->workspace($workspaceId, $uid);
        $matches = $this->native->payees()->searchForWorkspace($workspaceId, $uid, $args['query'] ?? '', $args['limit'] ?? 20);
        return ['workspaceId' => $workspaceId, 'items' => $matches];
    }

    public function snapshot(array $args, string $uid, bool $lock): array {
        $workspaceId = $args['workspaceId'];
        if ($lock) {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($this->db, $workspaceId);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
        $name = trim($args['name']);
        if ($name === '') {
            throw new \InvalidArgumentException('A counterparty name is required.');
        }
        return ['workspaceId' => $workspaceId, 'name' => $name];
    }

    public function create(array $state, string $uid): array {
        $workspaceId = $state['workspaceId'];
        return ['workspaceId' => $workspaceId, 'payee' => $this->native->payees()->create($workspaceId, $uid, $state['name'])];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        $workspaceId = $args['workspaceId'];
        $this->access->managerWorkspace($workspaceId, $uid);
        if (($refs['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId
            || (isset($refs['budgetcheck_payee_id']) && $this->native->payees()->loadForWorkspace($refs['budgetcheck_payee_id'], $workspaceId) === null)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public static function references(array $result): array {
        return ['budgetcheck_workspace_id' => $result['workspaceId'], 'budgetcheck_payee_id' => $result['payee']['id']];
    }
}
