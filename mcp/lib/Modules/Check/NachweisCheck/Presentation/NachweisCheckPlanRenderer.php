<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class NachweisCheckPlanRenderer {
    public static function receipt(array $plan): ?string {
        if (!isset($plan['project']['name'], $plan['activePlan']['version'], $plan['after']['vendor'], $plan['after']['currency'], $plan['after']['totalMinor'], $plan['after']['splits'])) {
            return null;
        }
        $after = $plan['after'];
        $lines = [
            'Record receipt for ' . PlanText::quoted($after['vendor']) . ' in project ' . PlanText::quoted($plan['project']['name']),
            'Invoice · ' . PlanText::quoted((string)($after['invoiceNo'] ?? 'no number')) . ' · ' . PlanText::inline($after['invoiceDate']),
            'Total · ' . PlanText::inline((string)$after['totalMinor']) . ' ' . PlanText::inline($after['currency']) . ' minor units',
            'Active financing plan version · ' . PlanText::inline((string)$plan['activePlan']['version']),
        ];
        if (($plan['duplicateWarning'] ?? false) === true) {
            $lines[] = 'Possible duplicate: NachweisCheck will keep this receipt and flag it for review.';
        }
        foreach ($after['splits'] as $split) {
            $lines[] = PlanText::inline($split['code']) . ' · ' . PlanText::quoted($split['title']) . ' · ' . PlanText::inline((string)$split['amountMinor']) . ' minor units';
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function time(array $plan): ?string {
        if (!isset($plan['project']['name'], $plan['workPackage']['title'], $plan['after']['date'], $plan['after']['minutes'])) {
            return null;
        }
        $after = $plan['after'];
        $lines = [
            'Record your own work time in project ' . PlanText::quoted($plan['project']['name']),
            'Work package · ' . PlanText::quoted($plan['workPackage']['title']),
            'Date · ' . PlanText::quoted($after['date']),
            'Minutes · ' . $after['minutes'],
        ];
        if (($after['note'] ?? '') !== '') {
            $lines[] = 'Note · ' . PlanText::quoted($after['note']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
