<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckProjects;

final class UpdateProject implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckProjects $projects) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_update_project',
            'edit',
            'Update editable ProjectCheck project details, dates, priority, tags, or an authorized existing customer after reviewing a before/after plan.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'customerId' => ['type' => 'integer', 'minimum' => 1],
                'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
                'detailedDescription' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000],
                'priority' => ['type' => 'string', 'enum' => ['Low', 'Medium', 'High', 'Critical']],
                'startDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'endDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'tags' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000],
            ],
            ['projectId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->projects->updateSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->projects->updateSnapshot(...),
            $this->projects->update(...),
            $this->projects->updateAuthorize(...),
            $this->projects->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
