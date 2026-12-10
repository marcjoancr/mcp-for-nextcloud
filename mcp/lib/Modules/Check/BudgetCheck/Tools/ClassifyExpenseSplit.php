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
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ClassifyExpenseSplit implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckExpenseSplits $splits) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_classify_expense_split', 'edit', 'Classify one existing booked expense and review exact shares before confirming. Assign a qualifying opening balance for expenses already included there.',
            ExpenseSplitSchema::TRANSACTION + [
                'version' => ['type' => 'integer', 'minimum' => 1],
                'payerId' => InternalDebtSchema::MEMBER,
                'scope' => ['type' => 'string', 'enum' => ['personal', 'common', 'mixed']],
                'method' => ['type' => 'string', 'enum' => ['amounts', 'basis_points']],
                'allocations' => ExpenseSplitSchema::ALLOCATIONS,
            ],
            ['workspaceId', 'transactionId', 'version', 'payerId', 'scope', 'method', 'allocations'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->splits->splitSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->splits->splitSnapshot(...), $this->splits->classify(...),
            $this->splits->authorizeSplit(...), BudgetCheckExpenseSplits::splitReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
