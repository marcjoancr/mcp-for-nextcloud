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
use OCA\Mcp\Modules\Check\BudgetCheck\Budgets\BudgetCheckTargetManagement;

final class ReadBudgetTargets implements Tool {
    public function __construct(private BudgetCheckTargetManagement $targets) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_budget_targets',
            'Read native monthly budget targets or omit yearMonth to inspect recurring default targets.',
            ['workspaceId' => BudgetCheckQuery::workspaceId(), 'yearMonth' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}$']],
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->targets->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
