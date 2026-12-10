<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptLinks;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class RemoveTransactionReceipt implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckReceiptLinks $receipts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_remove_transaction_receipt',
            'delete',
            'Remove a Nextcloud Files receipt reference from a BudgetCheck transaction after confirmation. The original file is preserved.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'transactionId' => ['type' => 'integer', 'minimum' => 1],
                'receiptId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Native BudgetCheck receipt link ID.'],
            ],
            ['workspaceId', 'transactionId', 'receiptId'],
            ['files' => ['read']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->receipts->removeSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->receipts->removeSnapshot(...), $this->receipts->remove(...),
            $this->receipts->authorizeRemoval(...), $this->receipts->removalReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
