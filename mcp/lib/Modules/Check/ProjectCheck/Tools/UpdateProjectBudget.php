<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\{ToolContext, ToolDefinition, WriteTool};
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckProjects;

final class UpdateProjectBudget implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckProjects $projects) {}
    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build('projectcheck_update_project_budget', 'edit', 'Update an editable ProjectCheck project budget using native validation and pricing rules after confirmation.', [
            'projectId' => ['type' => 'integer', 'minimum' => 1],
            'totalBudget' => ['type' => 'number', 'minimum' => 0],
            'hourlyRate' => ['type' => 'number', 'minimum' => 0],
            'costRateMode' => ['type' => 'string', 'enum' => ['project', 'employee', 'project_member']],
        ], ['projectId']);
    }
    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->projects->budgetSnapshot(...));
    }
    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->projects->budgetSnapshot(...), $this->projects->updateBudget(...), $this->projects->budgetAuthorize(...), $this->projects->references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
