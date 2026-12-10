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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckExpenseSplits;
use OCA\Mcp\Mcp\Tools\Tool;

final class ReadExpenseSplit implements Tool {
    public function __construct(private BudgetCheckExpenseSplits $splits) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition('budgetcheck_read_expense_split', 'Read visible allocations on one native BudgetCheck expense.',
            ExpenseSplitSchema::TRANSACTION, ['workspaceId', 'transactionId']);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->splits->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
