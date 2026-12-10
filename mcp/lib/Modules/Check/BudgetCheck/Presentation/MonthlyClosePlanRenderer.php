<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class MonthlyClosePlanRenderer {
    public static function render(array $plan): string {
        $before = $plan['before'] ?? [];
        $target = $plan['target'] ?? [];
        $close = ($target['action'] ?? '') === 'close';
        $lines = [
            ($close ? 'Close month ' : 'Reopen month ') . PlanText::inline($target['yearMonth'] ?? ''),
            'BudgetCheck workspace · ' . PlanText::quoted($before['workspaceName'] ?? ''),
        ];
        foreach (['income' => 'Recorded income', 'expense' => 'Recorded expense', 'netResult' => 'Ledger result'] as $field => $label) {
            if (isset($before['totals'][$field]['minor'])) {
                $lines[] = $label . ' · ' . (int)$before['totals'][$field]['minor'] . ' minor units '
                    . PlanText::inline($before['currencyCode'] ?? '');
            }
        }
        $lines[] = $close ? 'The confirmed snapshot locks this ledger month.' : 'Reopening allows ledger corrections and retains the original movements.';
        return implode("\n", $lines);
    }
}
