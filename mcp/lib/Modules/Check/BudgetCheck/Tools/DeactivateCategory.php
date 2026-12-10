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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckCategories;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class DeactivateCategory implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckCategories $categories) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_deactivate_category', 'delete',
            'Deactivate a category and retain its booked history. BudgetCheck also disables its recurring rules and retires its planned movements.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'categoryId' => ['type' => 'integer', 'minimum' => 1],
            ],
            ['workspaceId', 'categoryId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->categories->deactivateSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->categories->deactivateSnapshot(...),
            $this->categories->deactivate(...), $this->categories->authorize(...), $this->categories->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
