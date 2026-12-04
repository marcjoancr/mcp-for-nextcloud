<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class WorkTimeCheckPlanRenderer {
    public static function manualEntry(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['date'], $after['startTime'], $after['endTime'], $after['timezone'], $after['justification'])) {
            return null;
        }
        $lines = [
            'Manual time entry request for manager approval',
            'Date · ' . PlanText::inline((string)$after['date']),
            'Time · ' . PlanText::inline(substr((string)$after['startTime'], 11, 5) . '–' . substr((string)$after['endTime'], 11, 5) . ' (' . $after['timezone'] . ')'),
            'Justification · ' . PlanText::quoted((string)$after['justification']),
        ];
        if (($after['description'] ?? '') !== '') {
            $lines[] = 'Description · ' . PlanText::quoted((string)$after['description']);
        }
        foreach ($after['breaks'] ?? [] as $break) {
            if (!is_array($break) || !isset($break['start'], $break['end'], $break['minutes'])) {
                continue;
            }
            $kind = ($break['automatic'] ?? false) ? 'Automatic break' : 'Recorded break';
            $lines[] = $kind . ' · ' . PlanText::inline($break['start'] . '–' . $break['end'] . ' · ' . $break['minutes'] . ' min');
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
