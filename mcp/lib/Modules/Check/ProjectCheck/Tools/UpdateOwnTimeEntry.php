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
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckTimeEntries;

final class UpdateOwnTimeEntry implements WriteTool {
    public function __construct(
        private CheckLocalWrite $writes,
        private ProjectCheckTimeEntries $entries,
    ) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_update_own_time_entry',
            'edit',
            'Correct your own unsettled ProjectCheck time entry date, duration, or description after reviewing a confirmation plan.',
            [
                'timeEntryId' => ['type' => 'integer', 'minimum' => 1],
                'date' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'hours' => ['type' => 'number', 'minimum' => 0.01, 'maximum' => 24, 'description' => 'Hours with up to two decimal places.'],
                'description' => ['type' => 'string', 'maxLength' => 1000],
            ],
            ['timeEntryId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->entries->updateSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->entries->updateSnapshot(...),
            $this->entries->applyUpdate(...),
            $this->entries->authorize(...),
            $this->entries->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
