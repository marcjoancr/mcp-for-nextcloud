<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class MaintenanceCheckPlanRenderer {
    public static function draft(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['title'], $after['customerName'], $after['customerId'])) {
            return null;
        }
        $lines = [
            'Corrective work order draft ' . PlanText::quoted($after['title']),
            'Customer · ' . PlanText::quoted($after['customerName']) . ' (#' . $after['customerId'] . ')',
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
