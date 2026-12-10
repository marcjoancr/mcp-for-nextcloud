<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class CashCommitmentPlanRenderer {
    public static function render(string $tool, array $plan): string {
        if ($tool === 'budgetcheck_cancel_cash_commitment') {
            $commitment = $plan['commitment'] ?? [];
            return implode("\n", ['Cancel cash commitment #' . (int)($commitment['id'] ?? 0),
                self::amount($commitment['amountMinor'] ?? 0, $commitment['currencyCode'] ?? ''),
                'Expected date · ' . PlanText::inline($commitment['expectedDate'] ?? 'Unknown'),
                'Reason · ' . PlanText::quoted($plan['reason'] ?? ''), 'The original expectation remains in history.']);
        }
        if ($tool === 'budgetcheck_resolve_cash_commitment') {
            $commitment = $plan['commitment'] ?? [];
            $event = $plan['actualEvent'] ?? [];
            return implode("\n", ['Resolve cash commitment #' . (int)($commitment['id'] ?? 0),
                'Expected date · ' . PlanText::inline($plan['expectedDate'] ?? 'Unknown'),
                'Existing cash event #' . (int)($event['id'] ?? 0) . ' · ' . PlanText::inline($event['eventDate'] ?? ''),
                self::amount($event['amountMinor'] ?? 0, $event['currencyCode'] ?? ''),
                'The existing cash event remains as recorded.']);
        }
        $account = $plan['account'] ?? [];
        $intent = $plan['intent'] ?? [];
        return implode("\n", ['Schedule cash ' . PlanText::inline($intent['direction'] ?? ''),
            'Common account #' . (int)($account['id'] ?? 0) . ' · ' . PlanText::quoted($account['name'] ?? ''),
            self::amount($intent['amountMinor'] ?? 0, $account['currencyCode'] ?? ''),
            'Expected date · ' . PlanText::inline($intent['expectedDate'] ?? 'Unknown'),
            'Concept · ' . PlanText::quoted($intent['concept'] ?? ''), 'This records an expectation for the cash outlook.']);
    }

    private static function amount(int $minor, string $currency): string {
        return 'Amount · ' . $minor . ' minor units ' . PlanText::inline($currency);
    }
}
