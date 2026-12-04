<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;

final class ListTransactions implements Tool {
    public function __construct(private BudgetCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_list_transactions',
            "List BudgetCheck transactions in an explicit date range of up to one year.",
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'from' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                'to' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
            ] + BudgetCheckQuery::page(),
            ['workspaceId', 'from', 'to'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->listTransactions($arguments, $context->userId);
        return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
    }
}
