<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckProjects;

final class ChangeProjectStatus implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckProjects $projects) {}
    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build('projectcheck_change_project_status', 'edit', 'Change an accessible ProjectCheck project status through native transition validation after confirmation.', [
            'projectId' => ['type' => 'integer', 'minimum' => 1],
            'status' => ['type' => 'string', 'enum' => ['Active', 'On Hold', 'Completed', 'Cancelled', 'Archived']],
        ], ['projectId', 'status']);
    }
    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->projects->statusSnapshot(...));
    }
    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->projects->statusSnapshot(...), $this->projects->changeStatus(...), $this->projects->statusAuthorize(...), $this->projects->references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
