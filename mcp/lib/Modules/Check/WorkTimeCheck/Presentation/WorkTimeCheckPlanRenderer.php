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
    public static function ownTimeEntryCorrection(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['entryId'], $before['startTime'], $before['status'], $after['proposal'], $after['approval'])
            || !is_int($target['entryId']) || !is_string($before['startTime'])
            || !is_string($before['status']) || !is_array($after['proposal']) || !is_string($after['approval'])) {
            return null;
        }
        $lines = [
            'Request a correction for your WorkTimeCheck entry · ' . PlanText::inline((string)$target['entryId']),
            'Current entry · ' . PlanText::inline($before['startTime'] . ' – ' . (string)($before['endTime'] ?? 'open') . ' · ' . $before['status']),
        ];
        foreach ($after['proposal'] as $field => $value) {
            if (is_string($value)) {
                $lines[] = 'Proposed ' . PlanText::inline((string)$field) . ' · ' . PlanText::quoted($value);
            }
        }
        $lines[] = $after['approval'] === 'manager_approval'
            ? 'Native outcome · manager approval is currently available; WorkTimeCheck should leave the correction pending.'
            : 'Native outcome · no assignable manager is currently available; WorkTimeCheck may apply and auto-approve this correction.';
        $lines[] = 'Native notifications · WorkTimeCheck may notify approvers and may send an approval notification if it auto-approves.';
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function ownAbsence(array $plan): ?string {
        $absence = $plan['absence'] ?? [];
        if (!isset($absence['type'], $absence['start_date'], $absence['end_date'])
            || !is_string($absence['type']) || !is_string($absence['start_date']) || !is_string($absence['end_date'])) {
            return null;
        }
        $lines = [
            'Request your own WorkTimeCheck absence',
            'Type · ' . PlanText::inline($absence['type']),
            'Dates · ' . PlanText::inline($absence['start_date'] . ' – ' . $absence['end_date']),
        ];
        if (isset($absence['reason']) && $absence['reason'] !== '') {
            $lines[] = 'Reason · ' . PlanText::quoted((string)$absence['reason']);
        }
        $outcome = $plan['nativeOutcome'] ?? '';
        $lines[] = $outcome === 'pending_approval'
            ? 'Native outcome · manager approval is currently available; WorkTimeCheck should leave this request pending.'
            : 'Native outcome · no assignable manager is currently available; WorkTimeCheck may auto-approve this absence.';
        $lines[] = 'Native notifications · WorkTimeCheck may send HR office email. It may also notify a manager when approval is available, or send calendar and approval emails after automatic approval.';
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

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
