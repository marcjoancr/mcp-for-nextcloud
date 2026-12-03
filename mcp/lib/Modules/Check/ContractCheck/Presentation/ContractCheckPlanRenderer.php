<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ContractCheckPlanRenderer {
    public static function draft(array $plan): ?string {
        if (!isset($plan['after']['title'], $plan['after']['endDate'], $plan['after']['ownerUid'])) {
            return null;
        }
        $after = $plan['after'];
        $lines = [
            'Draft ' . PlanText::quoted($after['title']),
            'Type · ' . PlanText::inline($after['type']),
            'End date · ' . PlanText::inline($after['endDate']),
            'Notice · ' . PlanText::inline($after['noticeValue'] . ' ' . $after['noticeUnit'] . ' · ' . $after['noticeAnchor']),
            'Visibility · ' . PlanText::inline($after['scope']),
            'Owner · ' . PlanText::quoted($after['ownerUid']),
        ];
        if (isset($after['refNo'])) {
            $lines[] = 'Reference · ' . PlanText::quoted($after['refNo']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
