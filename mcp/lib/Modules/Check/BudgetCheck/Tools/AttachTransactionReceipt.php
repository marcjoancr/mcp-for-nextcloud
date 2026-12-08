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
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptLinks;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class AttachTransactionReceipt implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckReceiptLinks $receipts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_attach_transaction_receipt', 'edit',
            'Link an existing Nextcloud file to one BudgetCheck transaction after confirmation. The link does not copy or share the file. Retrieve visible links with includeReceipts in the transaction list.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'transactionId' => ['type' => 'integer', 'minimum' => 1],
                'fileId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Existing readable file ID from Nextcloud Files.'],
            ], ['workspaceId', 'transactionId', 'fileId'], ['files' => ['read']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->receipts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->receipts->snapshot(...), $this->receipts->apply(...), $this->receipts->authorize(...), $this->receipts->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
