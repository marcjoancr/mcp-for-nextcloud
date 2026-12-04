<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;

final class ReadForecast implements Tool {
    public function __construct(private BudgetCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_forecast',
            'Read BudgetCheck native month-to-date and projected household totals for the current month.',
            ['workspaceId' => BudgetCheckQuery::workspaceId()],
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->readForecast($arguments, $context->userId);
        return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
    }
}
