<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckRecurringOccurrenceHistory;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadRecurringOccurrenceHistory implements Tool
{
    public function __construct(private BudgetCheckRecurringOccurrenceHistory $history) {}

    public static function definition(): ToolDefinition
    {
        return CheckToolDefinition::build('budgetcheck', 'budgetcheck_read_recurring_occurrence_history', 'read', 'Read recorded recurring occurrence outcomes for an accessible BudgetCheck workspace.', [
            'workspaceId' => BudgetCheckQuery::workspaceId(),
            'ruleId' => ['type' => 'integer', 'minimum' => 1],
            'from' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
            'to' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'afterId' => ['type' => 'integer', 'minimum' => 1],
        ], ['workspaceId', 'ruleId']);
    }

    public function execute(array $arguments, ToolContext $context): array
    {
        $data = $this->history->read($arguments, $context->userId);
        return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
    }
}
