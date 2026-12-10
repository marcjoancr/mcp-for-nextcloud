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

final class CreateInternalProject implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckProjects $projects) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_create_internal_project',
            'create',
            'Review and create an active ProjectCheck internal project without creating or requiring a customer.',
            [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'description' => ['type' => 'string', 'maxLength' => 500],
                'detailedDescription' => ['type' => 'string', 'maxLength' => 2000],
            ],
            ['name'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->projects->internalSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->projects->internalSnapshot(...),
            $this->projects->create(...), $this->projects->internalAuthorize(...), $this->projects->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
