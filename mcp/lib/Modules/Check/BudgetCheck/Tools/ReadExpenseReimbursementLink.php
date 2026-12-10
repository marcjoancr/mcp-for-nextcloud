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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BudgetCheck\Reimbursements\BudgetCheckReimbursementLinks;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadExpenseReimbursementLink implements Tool {
    public function __construct(private BudgetCheckReimbursementLinks $links) {}

    public static function definition(): ToolDefinition {
        $id = ['type' => 'integer', 'minimum' => 1];
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_read_expense_reimbursement_link', 'read',
            'Read the ExpenseCheck reimbursement already linked to this BudgetCheck transaction, including any mismatch with the current source records.',
            ['workspaceId' => BudgetCheckQuery::workspaceId(), 'transactionId' => $id],
            ['workspaceId', 'transactionId'], ['expensecheck' => ['read']], 'expensecheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->links->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
