<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;

final class WorkTimeCheckToolDefinition {
    public static function compareOwnAbsencesWithDuty(): ToolDefinition {
        return new ToolDefinition(
            'worktimecheck_compare_own_absences_with_duty',
            'worktimecheck',
            'read',
            'Compare your own approved WorkTimeCheck absences with your own published DutyCheck shifts in a bounded date range.',
            [
                'type' => 'object',
                'properties' => [
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                ],
                'required' => ['from', 'to'],
                'additionalProperties' => false,
            ],
            'dutycheck',
            grantAllOf: ['dutycheck' => ['read']],
        );
    }

    public static function listOwnAbsences(): ToolDefinition {
        return new ToolDefinition(
            'worktimecheck_list_own_absences',
            'worktimecheck',
            'read',
            'List the current user’s own absences in a bounded date range, including their native approval status.',
            [
                'type' => 'object',
                'properties' => [
                    'from' => ['type' => 'string', 'format' => 'date'],
                    'to' => ['type' => 'string', 'format' => 'date'],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                    'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                ],
                'required' => ['from', 'to'],
                'additionalProperties' => false,
            ],
            'arbeitszeitcheck',
        );
    }

    public static function build(string $name, string $description, array $properties = [], string $operation = 'read', array $required = []): ToolDefinition {
        if ($operation !== 'read') {
            $properties[PlanState::ARGUMENT] = PlanState::property();
            $properties['operation_id'] = OperationJournal::property();
        }
        $schema = [
            'type' => 'object',
            'properties' => $properties + ($operation === 'read' ? [
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
            ] : []),
            'additionalProperties' => false,
        ];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        return new ToolDefinition(
            $name,
            'worktimecheck',
            $operation,
            $description,
            $schema,
            'arbeitszeitcheck',
        );
    }
}
