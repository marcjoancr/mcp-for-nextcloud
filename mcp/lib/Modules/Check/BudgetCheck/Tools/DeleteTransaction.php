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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTransactions;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class DeleteTransaction implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTransactions $transactions) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_delete_transaction',
            'delete',
            'Soft-delete one BudgetCheck transaction after confirmation and version validation. The native service blocks deletion in a closed month.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'transactionId' => ['type' => 'integer', 'minimum' => 1],
                'version' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Version returned by a BudgetCheck transaction read or list.'],
            ],
            ['workspaceId', 'transactionId', 'version'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->transactions->snapshotDelete(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->transactions->snapshotDelete(...), $this->transactions->applyDelete(...),
            $this->transactions->authorize(...), $this->transactions->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
