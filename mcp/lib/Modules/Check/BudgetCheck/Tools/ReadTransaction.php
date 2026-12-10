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

final class ReadTransaction implements Tool {
    public function __construct(private BudgetCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_transaction',
            'Read one BudgetCheck transaction by its native ID, including its planned or booked state.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'transactionId' => ['type' => 'integer', 'minimum' => 1],
            ],
            ['workspaceId', 'transactionId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->reader->readTransaction($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
