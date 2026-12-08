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
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Presentation\ProjectCheckRecords;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckProjects;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;

final class CreateProject implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckProjects $projects) {}
    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build('projectcheck_create_project', 'create', 'Create an Active ProjectCheck client project for an existing customer after confirmation.', [
            'customerId' => ['type' => 'integer', 'minimum' => 1],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            'description' => ['type' => 'string', 'maxLength' => 255],
            'detailedDescription' => ['type' => 'string', 'maxLength' => 65535],
            'totalBudget' => ['type' => 'number', 'minimum' => 0],
            'hourlyRate' => ['type' => 'number', 'minimum' => 0],
            'costRateMode' => ['type' => 'string', 'enum' => ['project', 'employee', 'project_member']],
        ], ['customerId', 'name']);
    }
    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->projects->createSnapshot(...));
    }
    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->projects->createSnapshot(...), $this->projects->create(...), $this->projects->createAuthorize(...), $this->projects->references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
