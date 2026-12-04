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

final class ReadProjectSummary implements Tool {
    public function __construct(private BudgetCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_project_summary',
            'Read native period and all-time totals for an authorized BudgetCheck project workspace. This does not link to a ProjectCheck project.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'yearMonth' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}$', 'description' => 'Optional calendar month intersecting the workspace project/billing period.'],
            ],
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->readProjectSummary($arguments, $context->userId);
        return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
    }
}
