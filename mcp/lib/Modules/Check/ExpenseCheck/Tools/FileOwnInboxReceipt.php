<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ExpenseCheck\Presentation\ExpenseCheckResult;
use OCA\Mcp\Modules\Check\ExpenseCheck\Writing\ExpenseCheckReceiptFiling;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class FileOwnInboxReceipt implements WriteTool {
    public function __construct(private ExpenseCheckReceiptFiling $filing) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('expensecheck', 'expensecheck_file_own_inbox_receipt', 'edit',
            'Attach one of your ExpenseCheck inbox receipts to an exact line on your editable claim after review.', [
                'receiptId' => ['type' => 'integer', 'minimum' => 1],
                'claimId' => ['type' => 'integer', 'minimum' => 1],
                'lineId' => ['type' => 'integer', 'minimum' => 1],
            ], ['receiptId', 'claimId', 'lineId'], grantAllOf: ['files' => ['read']]);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->filing->preview(self::definition(), $arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ExpenseCheckResult::structured($this->filing->execute(self::definition(), $arguments, $context->userId));
    }
}
