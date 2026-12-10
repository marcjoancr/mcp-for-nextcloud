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
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckTeam;

final class ChangeProjectTeam implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckTeam $team) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_change_project_team_member', 'edit',
            'Review and add a Nextcloud user to the ProjectCheck team, change the existing role, or remove native membership. Per-person cost mode requires an initial hourly rate when adding a member.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'memberUserId' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                'action' => ['type' => 'string', 'enum' => ['add', 'change_role', 'remove']],
                'role' => ['type' => 'string', 'enum' => ['Member', 'Manager']],
                'initialHourlyRate' => ['type' => 'number', 'minimum' => 0, 'maximum' => 99999999.99],
            ],
            ['projectId', 'memberUserId', 'action'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->team->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->team->snapshot(...),
            $this->team->apply(...), $this->team->authorize(...), $this->team->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
