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
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\BudgetCheck\Reimbursements\BudgetCheckReimbursementLinks;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class LinkExpenseReimbursement implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckReimbursementLinks $links) {}

    public static function definition(): ToolDefinition {
        $id = ['type' => 'integer', 'minimum' => 1];
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_link_expense_reimbursement', 'edit',
            'Review and link one settled ExpenseCheck reimbursement to an existing booked BudgetCheck expense with the same reimbursed amount and currency. Writes the unique association.',
            ['workspaceId' => BudgetCheckQuery::workspaceId(), 'transactionId' => $id, 'claimId' => $id],
            ['workspaceId', 'transactionId', 'claimId'], ['expensecheck' => ['read']], 'expensecheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->links->snapshot(...), $this->links->apply(...), $this->links->authorize(...),
            BudgetCheckReimbursementLinks::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
