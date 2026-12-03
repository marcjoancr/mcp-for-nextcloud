<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ExpenseCheckPlanRenderer {
    public static function draft(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['title'], $after['currency'], $after['ownerUid'])) {
            return null;
        }
        $lines = [
            'Expense draft ' . PlanText::quoted($after['title']),
            'Currency · ' . PlanText::inline($after['currency']),
            'Requester · ' . PlanText::quoted($after['ownerUid']),
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
