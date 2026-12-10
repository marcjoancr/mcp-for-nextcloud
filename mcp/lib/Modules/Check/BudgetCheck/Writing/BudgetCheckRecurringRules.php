<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

/** Restricts recurring expense rule changes to native manager access and exact workspace IDs. */
final class BudgetCheckRecurringRules {
    private const NATIVE_PREVIEW_LIMIT = 36;
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private ?IDBConnection $db = null,
    ) {}

    public function createSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        if ($lock) {
            $this->lockWorkspace($workspaceId);
            $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        }
        $categoryId = (int)$arguments['categoryId'];
        $category = $this->native->categories()->loadForWorkspace($categoryId, $workspaceId);
        if (!is_array($category) || ($category['isActive'] ?? false) !== true) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $direction = (string)($arguments['direction'] ?? 'expense');
        if (!in_array($direction, ['expense', 'income'], true) || ($category['type'] ?? null) !== $direction) {
            throw new \InvalidArgumentException('Choose an active category with the matching transaction direction.');
        }
        $after = [
            'workspaceId' => $workspaceId,
            'categoryId' => $categoryId,
            'direction' => $direction,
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

    public function createIncomeSnapshot(array $arguments, string $uid, bool $lock): array {
        $arguments['direction'] = 'income';
        return $this->createSnapshot($arguments, $uid, $lock);
    }

    public function create(array $state, string $uid): array {
        $after = $state['after'];
        $workspace = $this->access->managerWorkspace((int)$after['workspaceId'], $uid);
        $category = $this->native->categories()->loadForWorkspace((int)$after['categoryId'], (int)$after['workspaceId']);
        if (!is_array($category) || ($category['type'] ?? null) !== ($after['direction'] ?? null) || ($category['isActive'] ?? false) !== true) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('BudgetCheck category access changed. Review the recurring expense again.');
        }
        $rule = $this->native->recurringRules()->create((int)$after['workspaceId'], $uid, $after, $workspace, $category);
        return ['workspaceId' => (int)$after['workspaceId'], 'rule' => self::publicRule($rule)];
    }

    /** Project native occurrences without writing ledger rows. */
    public function previewOccurrences(array $arguments, string $uid): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->workspace($workspaceId, $uid);
        $ruleId = (int)$arguments['ruleId'];
        $rule = $this->loadRule($ruleId, $workspaceId, (string)$workspace['currencyCode']);
        $through = $arguments['through'] ?? null;
        if ($through !== null && (!is_string($through) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $through))) {
            throw new \InvalidArgumentException('through must be a calendar date in YYYY-MM-DD format.');
        }
        $projection = $this->native->recurringRules()->preview($ruleId, $uid, $through, $workspace);
        $transactions = $this->native->transactions();
        $occurrences = [];
        foreach ($projection['occurrences'] as $occurrence) {
            $date = (string)$occurrence['date'];
            $hasBook = $transactions->hasLiveOccurrenceForRecurringDate($workspaceId, $ruleId, $date, false);
            $hasPlan = $transactions->hasLiveOccurrenceForRecurringDate($workspaceId, $ruleId, $date, true);
            if ($hasBook || $hasPlan) {
                $status = 'generated';
                $transactionState = $hasBook ? 'booked' : 'planned';
            } elseif ($transactions->isMonthClosed($workspaceId, substr($date, 0, 7))) {
                $status = 'omitted';
                $transactionState = null;
            } else {
                $status = 'pending';
                $transactionState = null;
            }
            $occurrences[] = [
                'date' => $date,
                'amount' => $occurrence['amount'],
                'status' => $status,
                'transactionState' => $transactionState,
            ];
        }
        return [
            'workspaceId' => $workspaceId,
            'rule' => self::publicRule($rule),
            'through' => $through,
            'occurrences' => $occurrences,
            'statusDefinitions' => [
                'pending' => 'The occurrence is projected and can be materialised explicitly.',
                'generated' => 'A live ledger transaction already exists for this rule and date.',
                'omitted' => 'The occurrence falls in a closed month and native generation will skip it.',
            ],
        ];
    }

    /** Capture a manager-authorized, reviewable materialisation plan. */
    public function materializeSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $ruleId = (int)$arguments['ruleId'];
        if ($lock) {
            $this->lockRecurringWrite($workspaceId, $ruleId);
            $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        }
        $rule = $this->loadRule($ruleId, $workspaceId, (string)$workspace['currencyCode']);
        $through = (string)$arguments['through'];
        $preview = $this->previewOccurrences(['workspaceId' => $workspaceId, 'ruleId' => $ruleId, 'through' => $through], $uid);
        if (($rule['isActive'] ?? false) !== true) {
            throw new \InvalidArgumentException('The recurring rule is inactive.');
        }
        $previewed = $preview['occurrences'];
        if ($previewed === []) {
            throw new \InvalidArgumentException('There are no native occurrences in the requested date range.');
        }
        $lastPreviewed = $previewed[array_key_last($previewed)];
        $coverageEnd = isset($rule['endDate']) && $rule['endDate'] !== null && (string)$rule['endDate'] < $through
            ? (string)$rule['endDate']
            : $through;
        if (count($previewed) >= self::NATIVE_PREVIEW_LIMIT && $lastPreviewed['date'] < $coverageEnd) {
            throw new \InvalidArgumentException('The requested range exceeds the native preview limit. Materialise through an earlier occurrence date and continue in another reviewed batch.');
        }
        $category = $this->native->categories()->loadForWorkspace((int)$rule['categoryId'], $workspaceId);
        if (!is_array($category) || ($category['type'] ?? null) !== ($rule['direction'] ?? null) || ($category['isActive'] ?? false) !== true) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return [
            'target' => [
                'workspaceId' => $workspaceId,
                'workspaceName' => (string)$workspace['name'],
                'ruleId' => $ruleId,
                'ruleTitle' => (string)$rule['title'],
                'ruleUpdatedAt' => $rule['updatedAt'] ?? null,
                'direction' => (string)$rule['direction'],
                'postingMode' => (string)$rule['postingMode'],
                'through' => $through,
                'currencyCode' => (string)$workspace['currencyCode'],
                'currencyDecimals' => (int)$workspace['currencyDecimals'],
                'occurrences' => $preview['occurrences'],
            ],
            'after' => ['through' => $through],
        ];
    }

    public function materialize(array $state, string $uid): array {
        $workspaceId = (int)$state['target']['workspaceId'];
        $ruleId = (int)$state['target']['ruleId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $rule = $this->loadRule($ruleId, $workspaceId, (string)$workspace['currencyCode']);
        if (($rule['isActive'] ?? false) !== true) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('The recurring rule is inactive. Review the materialisation plan again.');
        }
        $category = $this->native->categories()->loadForWorkspace((int)$rule['categoryId'], $workspaceId);
        if (!is_array($category) || ($category['type'] ?? null) !== ($rule['direction'] ?? null) || ($category['isActive'] ?? false) !== true) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('BudgetCheck category access changed. Review the materialisation plan again.');
        }
        $result = $this->native->recurringRules()->generate(
            $ruleId,
            $uid,
            $workspace,
            $this->native->transactions(),
            $category,
            ['through' => (string)$state['after']['through']],
        );
        $result['appliedCount'] = (int)($result['count'] ?? 0);
        $result['skippedCount'] = (int)($result['skipped'] ?? 0);
        $result['omittedClosedCount'] = (int)($result['skippedClosed'] ?? 0);
        $result['postingMode'] = (string)$rule['postingMode'];
        return ['workspaceId' => $workspaceId, 'ruleId' => $ruleId, 'materialization' => $result];
    }

    public function authorizeMaterialization(array $arguments, string $uid, array $privateRefs): void {
        $workspaceId = (int)($privateRefs['budgetcheck_workspace_id'] ?? $arguments['workspaceId']);
        $ruleId = (int)($privateRefs['budgetcheck_recurring_rule_id'] ?? $arguments['ruleId']);
        if ($workspaceId !== (int)$arguments['workspaceId'] || $ruleId !== (int)$arguments['ruleId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $this->loadRule($ruleId, $workspaceId, (string)$workspace['currencyCode']);
    }

    public function materializationReferences(array $result): array {
        $workspaceId = $result['workspaceId'] ?? null;
        $ruleId = $result['ruleId'] ?? null;
        if (!is_int($workspaceId) || $workspaceId < 1 || !is_int($ruleId) || $ruleId < 1) {
            throw new \LogicException('BudgetCheck did not return valid recurring materialisation references.');
        }
        return ['budgetcheck_workspace_id' => $workspaceId, 'budgetcheck_recurring_rule_id' => $ruleId];
    }

    public function updateSnapshot(array $arguments, string $uid, bool $lock, string $direction = 'expense'): array {
        $workspaceId = (int)$arguments['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $ruleId = (int)$arguments['ruleId'];
        if ($lock) {
            $this->lockRecurringWrite($workspaceId, $ruleId);
            $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        }
        $rule = $this->loadRule($ruleId, $workspaceId, $workspace['currencyCode']);
        if (($rule['direction'] ?? null) !== $direction) {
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
                'updatedAt' => $rule['updatedAt'] ?? null,
                'postingMode' => (string)$rule['postingMode'],
            ],
            'after' => $changes,
        ];
    }

    public function update(array $state, string $uid, string $direction = 'expense'): array {
        $workspaceId = (int)$state['target']['workspaceId'];
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $rule = $this->loadRule((int)$state['target']['ruleId'], $workspaceId, (string)$workspace['currencyCode']);
        if (($rule['direction'] ?? null) !== $direction) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('The recurring rule direction changed. Review the update plan again.');
        }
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

    public function authorizeUpdate(array $arguments, string $uid, array $privateRefs, string $direction = 'expense'): void {
        $workspaceId = (int)($privateRefs['budgetcheck_workspace_id'] ?? $arguments['workspaceId']);
        $ruleId = (int)($privateRefs['budgetcheck_recurring_rule_id'] ?? $arguments['ruleId']);
        if ($workspaceId !== (int)$arguments['workspaceId'] || (isset($arguments['ruleId']) && $ruleId !== (int)$arguments['ruleId'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $workspace = $this->access->managerWorkspace($workspaceId, $uid);
        $rule = $this->loadRule($ruleId, $workspaceId, $workspace['currencyCode']);
        if (($rule['direction'] ?? null) !== $direction) {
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

    private function lockRecurringWrite(int $workspaceId, int $ruleId): void {
        $service = $this->native->recurringRules();
        if (method_exists($service, 'locksWorkspaceBeforeRule') && $service->locksWorkspaceBeforeRule()) {
            $this->lockWorkspace($workspaceId);
        }
        // Earlier native packages acquire the workspace lock during generation while holding the rule.
        $this->lockRule($workspaceId, $ruleId);
    }

    private function lockWorkspace(int $workspaceId): void {
        $lockClass = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
        if ($this->db === null || !$this->db->inTransaction() || !method_exists($lockClass, 'acquire')) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('The native workspace lock is unavailable.');
        }
        $lockClass::acquire($this->db, $workspaceId);
    }

    /** Serialize the confirmation snapshot with native edits that update the rule outside a workspace lock. */
    private function lockRule(int $workspaceId, int $ruleId): void {
        $query = $this->db?->getQueryBuilder();
        if ($query === null) {
            throw new \LogicException('The local recurring rule transaction is unavailable.');
        }
        // A no-op update takes the same row lock on supported database engines.
        $query->update('bc_recurring_rules')->set('updated_at', $query->createFunction('updated_at'))
            ->where($query->expr()->eq('workspace_id', $query->createNamedParameter($workspaceId, \PDO::PARAM_INT)))
            ->andWhere($query->expr()->eq('id', $query->createNamedParameter($ruleId, \PDO::PARAM_INT)))
            ->executeStatement();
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
