<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class InventoryCheckPlanRenderer {
    public static function adjustment(array $plan): ?string {
        if (!isset($plan['target']['itemName'], $plan['target']['locationName'], $plan['change']['delta'])) {
            return null;
        }
        $target = $plan['target'];
        $change = $plan['change'];
        $delta = (string)$change['delta'];
        $lines = [
            'Adjust stock for item ' . PlanText::quoted((string)$target['itemName'])
                . ' at location ' . PlanText::quoted((string)$target['locationName']),
            'Relative quantity change · ' . PlanText::inline($delta),
        ];
        if (isset($change['reason']) && $change['reason'] !== null) {
            $lines[] = 'Reason · ' . PlanText::quoted((string)$change['reason']);
        }
        if (isset($change['reasonCode']) && $change['reasonCode'] !== null) {
            $lines[] = 'Reason code · ' . PlanText::inline((string)$change['reasonCode']);
        }
        if (isset($change['lotCode']) && $change['lotCode'] !== null) {
            $lines[] = 'Lot or serial · ' . PlanText::quoted((string)$change['lotCode']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
