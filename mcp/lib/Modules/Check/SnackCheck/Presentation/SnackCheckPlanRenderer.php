<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class SnackCheckPlanRenderer {
    public static function consumption(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['itemName'], $after['siteName'], $after['quantity'], $after['lineTotalCents'], $after['currency'], $after['period'])) {
            return null;
        }
        $amount = intdiv($after['lineTotalCents'], 100) . '.' . str_pad((string)($after['lineTotalCents'] % 100), 2, '0', STR_PAD_LEFT);
        $lines = [
            'Personal consumption · ' . PlanText::quoted($after['itemName']),
            'Quantity · ' . PlanText::inline((string)$after['quantity']),
            'Charge · ' . PlanText::inline($amount . ' ' . $after['currency']),
            'Site · ' . PlanText::quoted($after['siteName']),
            'Period · ' . PlanText::inline($after['period']),
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
