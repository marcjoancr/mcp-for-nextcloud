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

    public static function requestOwnAbsence(): ToolDefinition {
        return new ToolDefinition(
            'worktimecheck_request_own_absence',
            'worktimecheck',
            'create',
            'After confirmation, submit an absence request for yourself through WorkTimeCheck. The confirmation states whether native policy currently predicts manager approval or automatic approval and lists the emails/calendar notifications that WorkTimeCheck may send.',
            [
                'type' => 'object',
                'properties' => [
                    'type' => ['type' => 'string', 'enum' => ['vacation', 'sick_leave', 'personal_leave', 'parental_leave', 'special_leave', 'unpaid_leave', 'home_office', 'business_trip', 'child_sick', 'overtime_comp']],
                    'startDate' => ['type' => 'string', 'format' => 'date'],
                    'endDate' => ['type' => 'string', 'format' => 'date'],
                    'reason' => ['type' => 'string', 'maxLength' => 1000],
                    PlanState::ARGUMENT => PlanState::property(),
                    'operation_id' => OperationJournal::property(),
                ],
                'required' => ['type', 'startDate', 'endDate'],
                'additionalProperties' => false,
            ],
            'arbeitszeitcheck',
        );
    }

    public static function requestOwnTimeEntryCorrection(): ToolDefinition {
        return self::build(
            'worktimecheck_request_own_time_entry_correction',
            'After confirmation, submit a correction proposal for your own WorkTimeCheck entry through the native correction service. WorkTimeCheck validates the proposal, records its audit trail, notifies approvers, and may auto-approve when its policy has no assignable manager.',
            [
                'entryId' => ['type' => 'integer', 'minimum' => 1],
                'justification' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 2000],
                'startTime' => ['type' => 'string', 'format' => 'date-time'],
                'endTime' => ['type' => 'string', 'format' => 'date-time'],
                'description' => ['type' => 'string', 'maxLength' => 512],
                'workLocation' => ['type' => 'string', 'enum' => ['', 'office', 'home', 'external']],
            ],
            'edit',
            ['entryId', 'justification'],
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
