<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Budgets\BudgetCheckTargetManagement;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ManageBudgetTargets implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTargetManagement $targets) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_manage_targets', 'edit',
            'Preview and edit monthly or default budget targets. Zero removes a target. To copy defaults, select a month and use copyDefaults without targets.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'yearMonth' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}$'],
                'copyDefaults' => ['type' => 'boolean'],
                'replaceExisting' => ['type' => 'boolean', 'description' => 'When copying defaults, replace existing monthly targets. The default keeps them.'],
                'targets' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 50, 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'categoryId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                        'plannedMinor' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9_999_999_999_999],
                    ],
                    'required' => ['categoryId', 'plannedMinor'],
                    'additionalProperties' => false,
                ]],
            ],
            ['workspaceId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->targets->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->targets->snapshot(...),
            $this->targets->apply(...), $this->targets->authorize(...), $this->targets->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
