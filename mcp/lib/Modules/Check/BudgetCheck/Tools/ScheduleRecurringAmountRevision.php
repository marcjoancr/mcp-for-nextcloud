<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckAmountRevisions;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ScheduleRecurringAmountRevision implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckAmountRevisions $revisions) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_schedule_recurring_amount_revision', 'edit',
            'Schedule a new amount from a civil effective date after reviewing the projected changes. Existing planned and booked rows retain their amounts.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'ruleId' => ['type' => 'integer', 'minimum' => 1],
                'effectiveDate' => InternalDebtSchema::DATE,
                'amountMinor' => InternalDebtSchema::AMOUNT,
            ],
            ['workspaceId', 'ruleId', 'effectiveDate', 'amountMinor'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->revisions->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->revisions->snapshot(...), $this->revisions->apply(...),
            $this->revisions->authorize(...), BudgetCheckAmountRevisions::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
