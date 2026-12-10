<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckMemberRates;

final class ReadProjectMemberRates implements Tool {
    public function __construct(private ProjectCheckMemberRates $rates) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_read_member_hourly_rates',
            'read',
            'Read the native effective-dated hourly rate history for a project team member. Requires ProjectCheck member-management authority.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'memberUserId' => ['type' => 'string', 'minLength' => 1],
            ],
            ['projectId', 'memberUserId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->rates->read($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
