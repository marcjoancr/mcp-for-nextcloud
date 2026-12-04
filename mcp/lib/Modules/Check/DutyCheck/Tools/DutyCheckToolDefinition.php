<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class DutyCheckToolDefinition {
    public static function listDraftTargets(): \OCA\Mcp\Mcp\Tools\ToolDefinition {
        return new \OCA\Mcp\Mcp\Tools\ToolDefinition(
            'dutycheck_list_draft_targets',
            'dutycheck',
            'read',
            'List bounded pages of open roster periods, active employees, and active locations available to the current DutyCheck planner.',
            [
                'type' => 'object',
                'properties' => [
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                ],
                'additionalProperties' => false,
            ],
            'dutycheck',
        );
    }

    public static function listOwnShifts(): ToolDefinition {
        return new ToolDefinition(
            'dutycheck_list_own_shifts',
            'dutycheck',
            'read',
            'List your published or closed DutyCheck shifts in a bounded date range. Notes and standby shifts are omitted.',
            [
                'type' => 'object',
                'properties' => [
                    'from' => [
                        'type' => 'string',
                        'format' => 'date',
                    ],
                    'to' => [
                        'type' => 'string',
                        'format' => 'date',
                    ],
                ],
                'required' => ['from', 'to'],
                'additionalProperties' => false,
            ],
            'dutycheck',
        );
    }

    public static function createShiftDraft(): \OCA\Mcp\Mcp\Tools\ToolDefinition {
        return \OCA\Mcp\Modules\Check\Tools\CheckToolDefinition::build(
            'dutycheck',
            'dutycheck_create_shift_draft',
            'create',
            'Add a shift assignment to an open DutyCheck roster period. Open periods remain drafts; published or closed periods are rejected by DutyCheck.',
            [
                'periodId' => ['type' => 'integer', 'minimum' => 1],
                'employeeId' => ['type' => 'integer', 'minimum' => 1],
                'locationId' => ['type' => 'integer', 'minimum' => 1],
                'dutyDate' => ['type' => 'string', 'format' => 'date'],
                'startTime' => ['type' => 'string', 'pattern' => '^(?:[01]\\d|2[0-3]):[0-5]\\d$'],
                'endTime' => ['type' => 'string', 'pattern' => '^(?:[01]\\d|2[0-3]):[0-5]\\d$'],
                'breakMinutes' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 240],
                'note' => ['type' => 'string', 'maxLength' => 512],
            ],
            ['periodId', 'employeeId', 'locationId', 'dutyDate', 'startTime', 'endTime'],
        );
    }
}
