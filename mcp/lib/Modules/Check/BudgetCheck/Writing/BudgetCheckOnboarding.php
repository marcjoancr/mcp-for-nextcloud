<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

/** Provides preview, confirmation authorization, and native writes for first-run setup. */
final class BudgetCheckOnboarding {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function workspaceSnapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireAppAccess($uid);
        $service = $this->native->access();
        $privacyMode = (string)($arguments['privacyMode'] ?? 'standard');
        if (!$service->canCreateWorkspace($uid, $privacyMode)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $name = trim((string)$arguments['name']);
        if ($name === '') {
            throw new \InvalidArgumentException('Workspace name is required.');
        }
        $type = (string)$arguments['type'];
        if ($type === 'project') {
            $start = self::date((string)($arguments['projectStartDate'] ?? ''));
            $end = self::date((string)($arguments['projectEndDate'] ?? ''));
            if ($end < $start) {
                throw new \InvalidArgumentException('Project end date must not be before its start date.');
            }
        } elseif ($type === 'household') {
            foreach (['projectStartDate', 'projectEndDate', 'projectTotalCapMinor', 'billingStartDate', 'billingEndDate', 'defaultVatRateBp'] as $field) {
                if (isset($arguments[$field])) {
                    throw new \InvalidArgumentException('Household workspaces do not accept project fields.');
                }
            }
        }
        $after = [
            'name' => $name,
            'type' => $type,
            'currencyCode' => $arguments['currencyCode'] ?? $service->getDefaultCurrency(),
            'timezone' => $arguments['timezone'] ?? $service->getDefaultTimezone(),
            'privacyMode' => $privacyMode,
        ];
        foreach (['primaryPlanningYear', 'fiscalYearStartMonth',
            'projectStartDate', 'projectEndDate', 'projectTotalCapMinor', 'billingStartDate', 'billingEndDate', 'defaultVatRateBp'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $after[$field] = $arguments[$field];
            }
        }
        return ['after' => $after];
    }

    private static function date(string $value): \DateTimeImmutable {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) !== 1
            || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
            throw new \InvalidArgumentException('Project workspaces require valid projectStartDate and projectEndDate values in YYYY-MM-DD format.');
        }
        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }

    public function createWorkspace(array $state, string $uid): array {
        $workspace = $this->native->workspaces()->createWorkspace($uid, $state['after']);
        return ['workspace' => [
            'id' => (int)$workspace['id'],
            'name' => (string)$workspace['name'],
            'type' => (string)$workspace['type'],
            'currencyCode' => (string)$workspace['currencyCode'],
            'role' => (string)$workspace['role'],
        ]];
    }

    public function authorizeWorkspace(array $arguments, string $uid, array $privateRefs): void {
        $this->access->requireAppAccess($uid);
        $privacyMode = (string)($arguments['privacyMode'] ?? 'standard');
        if (!$this->native->access()->canCreateWorkspace($uid, $privacyMode)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if (isset($privateRefs['budgetcheck_workspace_id'])) {
            $workspace = $this->native->workspaces()->getForUser($privateRefs['budgetcheck_workspace_id'], $uid);
            if ((int)$workspace['id'] !== $privateRefs['budgetcheck_workspace_id']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function workspaceReferences(array $result): array {
        $id = $result['workspace']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('BudgetCheck did not return a valid workspace identity.');
        }
        return ['budgetcheck_workspace_id' => $id];
    }

    public function categorySnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $name = trim((string)$arguments['name']);
        if ($name === '') {
            throw new \InvalidArgumentException('Category name is required.');
        }
        $after = ['workspaceId' => $workspaceId, 'name' => $name, 'type' => $arguments['type']];
        foreach (['groupKey', 'isSpecial'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $after[$field] = $arguments[$field];
            }
        }
        return [
            'target' => ['workspaceId' => $workspaceId, 'workspaceName' => (string)$workspace['name']],
            'after' => $after,
        ];
    }

    public function createCategory(array $state, string $uid): array {
        $after = $state['after'];
        $workspace = $this->access->managerWorkspace((int)$after['workspaceId'], $uid);
        $category = $this->native->categories()->create(
            (int)$after['workspaceId'],
            $uid,
            array_diff_key($after, ['workspaceId' => true]),
        );
        return ['category' => [
            'id' => (int)$category['id'],
            'workspaceId' => (int)$after['workspaceId'],
            'workspaceName' => (string)$workspace['name'],
            'name' => (string)$category['name'],
            'type' => (string)$category['type'],
            'isActive' => (bool)$category['isActive'],
        ]];
    }

    public function authorizeCategory(array $arguments, string $uid, array $privateRefs): void {
        $workspaceId = (int)($privateRefs['budgetcheck_workspace_id'] ?? $arguments['workspaceId']);
        if ($workspaceId !== (int)$arguments['workspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
        if (isset($privateRefs['budgetcheck_category_id'])) {
            $category = $this->native->categories()->loadForWorkspace($privateRefs['budgetcheck_category_id'], $workspaceId);
            if ($category === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function categoryReferences(array $result): array {
        $category = $result['category'] ?? [];
        $workspaceId = $category['workspaceId'] ?? null;
        $categoryId = $category['id'] ?? null;
        if (!is_int($workspaceId) || $workspaceId < 1 || !is_int($categoryId) || $categoryId < 1) {
            throw new \LogicException('BudgetCheck did not return valid category references.');
        }
        return ['budgetcheck_workspace_id' => $workspaceId, 'budgetcheck_category_id' => $categoryId];
    }
}
