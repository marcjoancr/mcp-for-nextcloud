<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class HomeCheckPlanRenderer {
    public static function order(array $plan): ?string {
        if (!isset($plan['before'], $plan['after'])) {
            return null;
        }
        $names = static fn (array $tiles): string => implode(' → ', array_map(
            static fn (array $tile): string => PlanText::quoted($tile['name']),
            $tiles,
        ));
        $lines = [
            'Reorder your HomeCheck navigation and the Nextcloud app menu',
            'Current · ' . $names($plan['before']),
            'New order · ' . $names($plan['after']),
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
