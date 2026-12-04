<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckPlanRenderer;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Writing\WorkTimeCheckManualEntries;

final class RequestOwnManualEntry implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private WorkTimeCheckManualEntries $entries) {}

    public static function definition(): ToolDefinition {
        return WorkTimeCheckToolDefinition::build(
            'worktimecheck_request_own_manual_entry',
            'After confirmation, submit your own manual time entry to the native WorkTimeCheck manager approval queue. Requires manual entries and manager approval to be enabled, and an assignable manager. No notification is sent.',
            [
            'date' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'startTime' => ['type' => 'string', 'pattern' => '^(?:[01]\\d|2[0-3]):[0-5]\\d$'],
                'endTime' => ['type' => 'string', 'pattern' => '^(?:[01]\\d|2[0-3]):[0-5]\\d$'],
                'justification' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 1000],
                'description' => ['type' => 'string', 'maxLength' => 512],
            ],
            'create',
            ['date', 'startTime', 'endTime', 'justification'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->entries->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->entries->withWriteLocks($arguments, $context->userId, fn (): array => $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->entries->snapshot(...),
            $this->entries->apply(...),
            $this->entries->authorize(...),
            $this->entries->references(...),
        ));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
