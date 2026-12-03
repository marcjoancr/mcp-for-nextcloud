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
}
