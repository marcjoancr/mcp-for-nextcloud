<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class AnnualPlanRenderer {
    public function revision(array $plan): ?string {
        $after = $plan['preview']['after'] ?? [];
        if (!isset($after['months'])) {
            return null;
        }
        $label = $after['title'] ?? null;
        $price = $after['knownAnnualPriceMinor'] ?? null;
        $lines = [$label === null ? 'Revise annual plan ' . (int)($plan['planId'] ?? 0) : 'Annual plan · ' . PlanText::quoted($label),
            'Annual price · ' . self::amount($price)];
        foreach ($after['months'] as $month) {
            $lines[] = 'Month ' . (int)$month['month'] . ' · planned ' . self::amount($month['plannedMinor'])
                . ' · reserve ' . self::amount($month['reserveMinor']);
        }
        return implode("\n\n", $lines);
    }

    public function actual(array $plan): ?string {
        $target = $plan['preview']['target'] ?? [];
        if (!isset($plan['planId'], $plan['transactionId'])) {
            return null;
        }
        return implode("\n\n", [
            'Link booked transaction ' . (int)$plan['transactionId'] . ' to annual plan ' . (int)$plan['planId'] . '.',
            'Booking date · ' . (isset($target['bookingDate']) ? PlanText::inline($target['bookingDate']) : 'unknown'),
        ]);
    }

    private static function amount(?int $minor): string {
        return $minor === null ? 'unknown' : $minor . ' minor units';
    }
}
