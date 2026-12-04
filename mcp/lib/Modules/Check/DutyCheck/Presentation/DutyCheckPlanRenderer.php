<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class DutyCheckPlanRenderer {
    public static function shiftDraft(array $plan): ?string {
        $period = $plan['period'] ?? [];
        $assignment = $plan['assignment'] ?? [];
        if (!isset($period['id'], $period['startDate'], $period['endDate'], $assignment['employeeId'],
            $assignment['locationId'], $assignment['dutyDate'], $assignment['startTime'], $assignment['endTime'])) {
            return null;
        }
        return implode("\n\n", [
            'Add a shift assignment to open DutyCheck roster period ' . PlanText::inline((string)$period['id'])
                . ' (' . PlanText::inline((string)$period['startDate']) . ' – ' . PlanText::inline((string)$period['endDate']) . ')',
            'Employee · ' . PlanText::inline((string)$assignment['employeeId']) . ' · location ' . PlanText::inline((string)$assignment['locationId']),
            'Shift · ' . PlanText::inline((string)$assignment['dutyDate']) . ' ' . PlanText::inline((string)$assignment['startTime'])
                . '–' . PlanText::inline((string)$assignment['endTime']),
            'Roster state · draft; no publication is performed.',
        ]);
    }
}
