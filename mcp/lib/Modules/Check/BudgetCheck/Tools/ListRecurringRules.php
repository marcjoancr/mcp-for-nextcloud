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
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
final class ListRecurringRules implements Tool {
    public function __construct(private BudgetCheckReader $reader) {}
    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('budgetcheck', 'budgetcheck_list_recurring_rules', 'read',
            'List recurring transaction rules in a BudgetCheck workspace you can access.',
            ['workspaceId' => BudgetCheckQuery::workspaceId()] + BudgetCheckQuery::page(), ['workspaceId']);
    }
    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->listRecurringRules($arguments, $context->userId);
        return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
    }
}
