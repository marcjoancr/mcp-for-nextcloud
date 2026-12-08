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

/** Restricts recurring expense rule changes to native manager access and exact workspace IDs. */
final class BudgetCheckRecurringRules {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function createSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $categoryId = (int)$arguments['categoryId'];
        $category = $this->native->categories()->loadForWorkspace($categoryId, $workspaceId);
        if (!is_array($category) || ($category['isActive'] ?? false) !== true) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (($category['type'] ?? null) !== 'expense') {
            throw new \InvalidArgumentException('Choose an active expense category.');
        }
        $after = [
            'workspaceId' => $workspaceId,
            'categoryId' => $categoryId,
            'direction' => 'expense',
            'title' => trim((string)$arguments['title']),
            'amountMinor' => (int)$arguments['amountMinor'],
            'frequency' => $arguments['frequency'],
            'postingMode' => $arguments['postingMode'] ?? 'plan',
        ];
        foreach (['intervalCount', 'startDate', 'endDate'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $after[$field] = $arguments[$field];
            }
        }
        return [
            'target' => [
                'workspaceId' => $workspaceId,
                'workspaceName' => (string)$workspace['name'],
                'categoryId' => $categoryId,
                'categoryName' => (string)$category['name'],
                'currencyCode' => (string)$workspace['currencyCode'],
                'currencyDecimals' => (int)$workspace['currencyDecimals'],
            ],
            'after' => $after,
        ];
    }

    public function create(array $state, string $uid): array {
        $after = $state['after'];
        $workspace = $this->access->managerWorkspace((int)$after['workspaceId'], $uid);
        $category = $this->native->categories()->loadForWorkspace((int)$after['categoryId'], (int)$after['workspaceId']);
        if (!is_array($category) || ($category['type'] ?? null) !== 'expense' || ($category['isActive'] ?? false) !== true) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('BudgetCheck category access changed. Review the recurring expense again.');
        }
        $rule = $this->native->recurringRules()->create((int)$after['workspaceId'], $uid, $after, $workspace, $category);
        return ['workspaceId' => (int)$after['workspaceId'], 'rule' => self::publicRule($rule)];
    }

    public function updateSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $ruleId = (int)$arguments['ruleId'];
        $rule = $this->loadRule($ruleId, $workspaceId, $workspace['currencyCode']);
        if (($rule['direction'] ?? null) !== 'expense') {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $changes = [];
        foreach (['title', 'amountMinor', 'frequency', 'intervalCount', 'startDate', 'endDate', 'nextDueDate', 'postingMode', 'isActive'] as $field) {
            if (array_key_exists($field, $arguments)) {
                $changes[$field] = $arguments[$field];
            }
        }
        if ($changes === []) {
            throw new \InvalidArgumentException('Provide at least one recurring expense field to update.');
        }
        return [
            'target' => [
                'workspaceId' => $workspaceId,
                'workspaceName' => (string)$workspace['name'],
                'ruleId' => $ruleId,
                'currencyCode' => (string)$workspace['currencyCode'],
                'currencyDecimals' => (int)$workspace['currencyDecimals'],
            ],
            'before' => [
                'title' => (string)$rule['title'],
                'amountMinor' => (int)($rule['amount']['minor'] ?? 0),
                'frequency' => (string)$rule['frequency'],
                'categoryId' => (int)$rule['categoryId'],
                'intervalCount' => (int)($rule['intervalCount'] ?? 1),
                'startDate' => $rule['startDate'] ?? null,
                'endDate' => $rule['endDate'] ?? null,
                'nextDueDate' => (string)$rule['nextDueDate'],
                'isActive' => (bool)$rule['isActive'],
                'postingMode' => (string)$rule['postingMode'],
            ],
            'after' => $changes,
        ];
    }

    public function update(array $state, string $uid): array {
        $workspaceId = (int)$state['target']['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        try {
            $rule = $this->native->recurringRules()->update((int)$state['target']['ruleId'], $uid, $state['after'], $workspace);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return ['workspaceId' => $workspaceId, 'rule' => self::publicRule($rule)];
    }

    public function authorizeCreate(array $arguments, string $uid, array $privateRefs): void {
        $workspaceId = (int)($privateRefs['budgetcheck_workspace_id'] ?? $arguments['workspaceId']);
        if ($workspaceId !== (int)$arguments['workspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        if (isset($privateRefs['budgetcheck_recurring_rule_id'])) {
            $this->loadRule($privateRefs['budgetcheck_recurring_rule_id'], $workspaceId, $workspace['currencyCode']);
        }
    }

    public function authorizeUpdate(array $arguments, string $uid, array $privateRefs): void {
        $workspaceId = (int)($privateRefs['budgetcheck_workspace_id'] ?? $arguments['workspaceId']);
        $ruleId = (int)($privateRefs['budgetcheck_recurring_rule_id'] ?? $arguments['ruleId']);
        if ($workspaceId !== (int)$arguments['workspaceId'] || (isset($arguments['ruleId']) && $ruleId !== (int)$arguments['ruleId'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $rule = $this->loadRule($ruleId, $workspaceId, $workspace['currencyCode']);
        if (($rule['direction'] ?? null) !== 'expense') {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        $workspaceId = $result['workspaceId'] ?? null;
        $ruleId = $result['rule']['id'] ?? null;
        if (!is_int($workspaceId) || $workspaceId < 1 || !is_int($ruleId) || $ruleId < 1) {
            throw new \LogicException('BudgetCheck did not return valid recurring rule references.');
        }
        return ['budgetcheck_workspace_id' => $workspaceId, 'budgetcheck_recurring_rule_id' => $ruleId];
    }

    private function loadRule(int $ruleId, int $workspaceId, string $currencyCode): array {
        if ($this->native->recurringRules()->ownerWorkspaceId($ruleId) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        try {
            return $this->native->recurringRules()->loadHydrated($ruleId, $currencyCode);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }

    private static function publicRule(array $rule): array {
        $public = array_intersect_key($rule, array_flip([
            'id', 'categoryId', 'direction', 'title', 'amountMinor', 'amount', 'frequency',
            'intervalCount', 'startDate', 'endDate', 'nextDueDate', 'postingMode', 'isActive',
        ]));
        if (!isset($public['amountMinor']) && isset($rule['amount']['minor'])) {
            $public['amountMinor'] = (int)$rule['amount']['minor'];
        }
        return $public;
    }
}
