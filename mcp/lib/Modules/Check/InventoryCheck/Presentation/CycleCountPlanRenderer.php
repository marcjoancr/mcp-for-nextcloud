<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class CycleCountPlanRenderer {
    public static function create(array $plan): string {
        $after = $plan['after'] ?? [];
        return 'Create a cycle count ' . PlanText::quoted($after['name'] ?? '')
            . ' at ' . PlanText::quoted($after['locationName'] ?? '')
            . ' (#' . (int)($after['locationId'] ?? 0) . ').'
            . "\nThe native count selects untracked items when confirmed.";
    }

    public static function start(array $plan): string {
        $before = $plan['before'] ?? [];
        return 'Start cycle count #' . (int)($before['campaignId'] ?? 0)
            . ' · ' . PlanText::quoted($before['name'] ?? '')
            . ' · ' . (int)($before['linesTotal'] ?? 0) . ' lines';
    }

    public static function count(array $plan): string {
        $before = $plan['before'] ?? [];
        return 'Record physical count for item #' . (int)($before['itemId'] ?? 0)
            . ' on line #' . (int)($before['lineId'] ?? 0)
            . "\nFrozen quantity · " . PlanText::inline((string)($before['systemQty'] ?? ''))
            . "\nPrevious count · " . PlanText::inline((string)($before['qtyCountedBefore'] ?? 'unknown'))
            . "\nCounted quantity · " . PlanText::inline((string)($plan['after']['qtyCounted'] ?? ''));
    }

    public static function close(array $plan): string {
        $before = $plan['before'] ?? [];
        $sample = $before['lines'] ?? [];
        $lines = [
            'Close cycle count #' . (int)($before['campaignId'] ?? 0) . ' at location #' . (int)($before['locationId'] ?? 0),
            'Reviewed lines · ' . (int)($before['linesTotal'] ?? 0),
        ];
        foreach (array_slice($sample, 0, 10) as $line) {
            $lines[] = 'Item #' . (int)$line['itemId'] . ' · ' . PlanText::inline((string)$line['systemQty'])
                . ' → ' . PlanText::inline((string)$line['qtyCounted']);
        }
        if ((int)($before['linesTotal'] ?? 0) > 10) {
            $lines[] = 'Showing the first 10 lines. Read the campaign for the complete scoped roster.';
        }
        return implode("\n", $lines);
    }
}
