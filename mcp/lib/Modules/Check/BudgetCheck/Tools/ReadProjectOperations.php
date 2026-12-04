<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadProjectOperations implements Tool {
    /** @param Closure(string, int):array $projectForActor */
    public function __construct(private BudgetCheckReader $reader, private Closure $projectForActor) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_read_project_operations', 'read',
            'Read a BudgetCheck project workspace and a ProjectCheck project chosen by their exact IDs. Returns their separate native summaries. The apps do not store a relationship between these records.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'yearMonth' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}$'],
            ],
            ['workspaceId', 'projectId'],
            ['projectcheck' => ['read']],
            'projectcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $budget = $this->reader->readProjectSummary($arguments, $context->userId);
        $project = ($this->projectForActor)($context->userId, $arguments['projectId']);
        $result = ['budgetcheck' => $budget, 'projectcheck' => $project];
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
