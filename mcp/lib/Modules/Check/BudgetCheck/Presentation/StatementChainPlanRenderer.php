<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class StatementChainPlanRenderer {
    public static function render(array $plan): string {
        $currency = PlanText::inline($plan['currencyCode'] ?? '');
        $prior = $plan['prior'] ?? [];
        $current = $plan['current'] ?? [];
        return implode("\n", [
            'Link consecutive statements for treasury account #' . (int)($plan['accountId'] ?? 0),
            self::closing('Prior', $prior, $currency),
            self::closing('Current', $current, $currency),
            'Coverage starts after the prior closing date and includes the current closing date.',
            'The existing statement rows and treasury movements are preserved.',
        ]);
    }

    private static function closing(string $label, array $statement, string $currency): string {
        return $label . ' statement #' . (int)($statement['importId'] ?? 0)
            . ' · ' . PlanText::inline($statement['closingDate'] ?? '')
            . ' · ' . (int)($statement['closingBalanceMinor'] ?? 0) . ' minor units ' . $currency;
    }
}
