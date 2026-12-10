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

final class BudgetCheckAmountRevisions {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function read(array $arguments, string $uid): array {
        $this->access->workspace($arguments['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->recurringRules()->amountRevisionsForWorkspace(
            $arguments['workspaceId'], $arguments['ruleId'], $uid,
        ));
    }

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->access->managerWorkspace($arguments['workspaceId'], $uid);
        $preview = self::nativeResult(fn (): array => $this->native->recurringRules()->previewAmountRevision(
            $arguments['ruleId'], $uid, $arguments['effectiveDate'], $arguments['amountMinor'], $workspace,
        ));
        return ['target' => $preview, 'after' => ['effectiveDate' => $preview['effectiveDate'], 'amountMinor' => $preview['amountMinor']]];
    }

    public function apply(array $state, string $uid): array {
        $target = $state['target'];
        $workspace = $this->access->managerWorkspace((int)$target['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->recurringRules()->scheduleAmountRevision(
            (int)$target['ruleId'], $uid, $target['effectiveDate'], (int)$target['amountMinor'], $target['previewHash'], $workspace,
        ));
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $this->access->managerWorkspace($arguments['workspaceId'], $uid);
        if ($refs === []) {
            return;
        }
        if (($refs['budgetcheck_workspace_id'] ?? null) !== $arguments['workspaceId']
            || ($refs['budgetcheck_recurring_rule_id'] ?? null) !== $arguments['ruleId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $revisions = $this->read($arguments, $uid);
        if (!in_array($refs['budgetcheck_amount_revision_id'] ?? null, array_column($revisions['items'], 'id'), true)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public static function references(array $result): array {
        return [
            'budgetcheck_workspace_id' => $result['workspaceId'],
            'budgetcheck_recurring_rule_id' => $result['ruleId'],
            'budgetcheck_amount_revision_id' => $result['revision']['id'],
        ];
    }

    /** @param Closure():array $effect */
    private static function nativeResult(Closure $effect): array {
        try {
            return $effect();
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }
}
