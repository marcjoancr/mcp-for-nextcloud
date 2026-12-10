<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptLinks;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListTransactionReceipts implements Tool {
    /** @param Closure(array, string):bool $grant */
    public function __construct(private BudgetCheckReceiptLinks $receipts, private Closure $grant) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_list_transaction_receipts',
            'read',
            'List receipts for one BudgetCheck transaction that are visible through BudgetCheck and Nextcloud Files.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'transactionId' => ['type' => 'integer', 'minimum' => 1],
            ],
            ['workspaceId', 'transactionId'],
            ['files' => ['read']],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        if (!(($this->grant)(['grantAllOf' => ['files' => ['read']]] + self::definition()->toArray(), $context->userId))) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $links = $this->receipts->readVisible((int)$arguments['workspaceId'], [(int)$arguments['transactionId']], $context->userId);
        $result = [
            'workspaceId' => (int)$arguments['workspaceId'],
            'transactionId' => (int)$arguments['transactionId'],
            'receipts' => $links[(int)$arguments['transactionId']] ?? [],
        ];
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
