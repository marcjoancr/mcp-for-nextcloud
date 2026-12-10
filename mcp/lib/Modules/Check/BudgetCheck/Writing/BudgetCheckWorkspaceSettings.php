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
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\WorkspaceRecord;
use OCP\IDBConnection;

final class BudgetCheckWorkspaceSettings {
    private Closure $lockWorkspace;

    /** @param null|Closure(IDBConnection, int):void $lockWorkspace */
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private WorkspaceRecord $record,
        private IDBConnection $db,
        ?Closure $lockWorkspace = null,
    ) {
        $this->lockWorkspace = $lockWorkspace ?? static function (IDBConnection $db, int $workspaceId): void {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($db, $workspaceId);
        };
    }

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = $arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        if ($lock) {
            ($this->lockWorkspace)($this->db, $workspaceId);
            $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        }
        $after = array_diff_key($arguments, array_fill_keys(['workspaceId', 'confirm', 'operation_id', 'plan_state'], true));
        if ($after === []) {
            throw new \InvalidArgumentException('At least one workspace setting is required.');
        }
        if (isset($after['name'])) {
            $after['name'] = trim($after['name']);
            if ($after['name'] === '') {
                throw new \InvalidArgumentException('Workspace name is required.');
            }
        }
        $unavailable = $workspace['type'] === 'project'
            ? ['primaryPlanningYear', 'autoCopyBudgetsFromPreviousMonth', 'includeSpecialsInTotalsDefault',
                'generatePlannedFromBudgetsDefault', 'defaultSavingsTargetMode', 'defaultSavingsTargetPercentBp', 'defaultSavingsTargetMinor']
            : ['projectStartDate', 'projectEndDate', 'billingStartDate', 'billingEndDate', 'projectTotalCapMinor'];
        if (array_intersect_key($after, array_flip($unavailable)) !== []) {
            throw new \InvalidArgumentException('Some settings are unavailable for this workspace type.');
        }
        if (isset($after['privacyMode']) && $after['privacyMode'] !== $workspace['privacyMode']
            && ($workspace['capabilities']['canManagePrivacy'] ?? false) !== true) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $current = $this->record->build($workspace);
        return [
            'target' => ['workspaceId' => $workspaceId, 'name' => $workspace['name']],
            'revision' => $current['revision'],
            'before' => array_intersect_key($current, $after),
            'after' => $after,
        ];
    }

    public function apply(array $state, string $uid): array {
        $workspace = $this->native->workspaces()->updateWorkspace($state['target']['workspaceId'], $uid, $state['after']);
        return ['workspace' => $this->record->build($workspace)];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $workspaceId = $arguments['workspaceId'];
        if (($refs['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
    }

    public function references(array $result): array {
        return ['budgetcheck_workspace_id' => $result['workspace']['id']];
    }
}
