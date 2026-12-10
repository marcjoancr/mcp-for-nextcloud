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
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptLinks;

final class ListTransactions implements Tool {
    /** @param Closure(array, string):bool $grant */
    public function __construct(
        private BudgetCheckReader $reader,
        private BudgetCheckReceiptLinks $receipts,
        private Closure $grant,
    ) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_list_transactions',
            "List BudgetCheck transactions in an explicit date range of up to one year.",
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'includeReceipts' => ['type' => 'boolean', 'description' => 'Include receipts visible in BudgetCheck and readable Files references. Requires a Files read grant.'],
                'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                'categoryId' => ['type' => 'integer', 'minimum' => 1],
                'bookingStatusId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Filter by the native project booking status.'],
                'payeeId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Filter by a native BudgetCheck counterparty.'],
                'externalRef' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 128, 'description' => 'Match the exact native external reference. Requires the BudgetCheck ledger filter companion.'],
                'isPlanned' => ['type' => 'boolean', 'description' => 'True selects forecast rows; false selects booked rows. Requires the BudgetCheck ledger filter companion.'],
                'receiptId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Match a visible native receipt ID. Requires a Files read grant and the BudgetCheck ledger filter companion.'],
                'q' => ['type' => 'string', 'maxLength' => 180, 'description' => 'Native search across transaction title, notes and linked counterparty name.'],
                'isSpecial' => ['type' => 'boolean', 'description' => 'Filter by the native special-transaction flag.'],
            ] + BudgetCheckQuery::page(),
            ['workspaceId', 'from', 'to'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $includeReceipts = $arguments['includeReceipts'] ?? false;
        $receiptId = $arguments['receiptId'] ?? null;
        if (($includeReceipts || $receiptId !== null) && !($this->grant)(['grantAllOf' => ['files' => ['read']]] + self::definition()->toArray(), $context->userId)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if ($receiptId !== null) {
            $this->receipts->authorizeLedgerFilter((int)$arguments['workspaceId'], $receiptId, $context->userId);
        }
        $data = $this->reader->listTransactions($arguments, $context->userId);
        if ($includeReceipts) {
            $links = $this->receipts->readVisible($data['workspaceId'], array_column($data['transactions'], 'id'), $context->userId);
            foreach ($data['transactions'] as &$transaction) {
                $transaction['receipts'] = $links[$transaction['id']] ?? [];
            }
            unset($transaction);
        }
        return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
    }
}
