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
use OCA\Mcp\Mcp\Tools\Tool;

final class ReadRecurringAmountRevisions implements Tool {
    public function __construct(private BudgetCheckAmountRevisions $revisions) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition('budgetcheck_read_recurring_amount_revisions', 'Read the native effective-dated amount revisions for one accessible BudgetCheck recurring rule.', [
            'workspaceId' => BudgetCheckQuery::workspaceId(),
            'ruleId' => ['type' => 'integer', 'minimum' => 1],
        ], ['workspaceId', 'ruleId']);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->revisions->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
