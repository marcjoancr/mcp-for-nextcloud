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
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckMemberRates;

final class AppendProjectMemberRate implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckMemberRates $rates) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_append_member_hourly_rate',
            'edit',
            'Append a manager-approved effective-dated hourly rate for an active ProjectCheck team member after reviewing the dated rate history.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'memberUserId' => ['type' => 'string', 'minLength' => 1],
                'hourlyRate' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 99999999.99],
                'effectiveFrom' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
            ],
            ['projectId', 'memberUserId', 'hourlyRate', 'effectiveFrom'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->rates->appendSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->rates->appendSnapshot(...),
            $this->rates->append(...),
            $this->rates->authorize(...),
            $this->rates->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
