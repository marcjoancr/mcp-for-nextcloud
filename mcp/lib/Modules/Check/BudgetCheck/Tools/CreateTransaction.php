<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTransactions;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateTransaction implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTransactions $transactions) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('budgetcheck', 'budgetcheck_create_transaction', 'create',
            'Create one income or expense transaction in an authorized BudgetCheck workspace after reviewing its native validation and confirmation plan.', [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'categoryId' => ['type' => 'integer', 'minimum' => 1],
                'direction' => ['type' => 'string', 'enum' => ['income', 'expense']],
                'bookingDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'amountMinor' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999999999999, 'description' => 'Positive amount in the workspace currency minor units.'],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'notes' => ['type' => 'string', 'maxLength' => 2000],
            ], ['workspaceId', 'categoryId', 'direction', 'bookingDate', 'amountMinor', 'title']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->transactions->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->transactions->snapshot(...), $this->transactions->apply(...), $this->transactions->authorize(...), $this->transactions->references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
