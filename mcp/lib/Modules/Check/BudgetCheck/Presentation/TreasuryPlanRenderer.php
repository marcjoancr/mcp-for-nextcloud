<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class TreasuryPlanRenderer {
    public function account(array $plan): ?string {
        $account = $plan['treasury']['after'] ?? [];
        if (!isset($account['name'], $account['scope'], $account['openingEffectiveDate'], $account['openingBalanceMinor'], $account['currencyCode'])) {
            return null;
        }
        return implode("\n\n", [
            'Cash account · ' . PlanText::quoted($account['name']) . ' · ' . PlanText::inline($account['scope']),
            'Declared opening · ' . self::amount($account['openingBalanceMinor'], $account['currencyCode'])
                . ' · ' . PlanText::inline($account['openingEffectiveDate']),
        ]);
    }

    public function event(array $plan): ?string {
        $event = $plan['treasury'] ?? [];
        if (!isset($event['eventKind'], $event['eventDate'], $event['amountMinor'], $event['currencyCode'], $event['accountBalancesBeforeMinor'])) {
            return null;
        }
        $currency = $event['currencyCode'];
        $lines = [PlanText::inline($event['eventKind']) . ' · ' . self::amount($event['amountMinor'], $currency)
            . ' · ' . PlanText::inline($event['eventDate'])];
        foreach ($event['accountBalancesBeforeMinor'] as $id => $before) {
            $lines[] = 'Account ' . $id . ' · ' . self::amount($before, $currency)
                . ' → ' . self::amount($event['accountBalancesAfterMinor'][$id], $currency);
        }
        $lines[] = 'Effect on common cash · ' . self::amount($event['commonCashEffectMinor'], $currency);
        $settlement = $event['obligationSettlementLink']['settlementId'] ?? null;
        if ($settlement !== null) {
            $lines[] = 'Existing payment settlement · ' . (int)$settlement;
        }
        return implode("\n\n", $lines);
    }

    private static function amount(int $minor, string $currency): string {
        return $minor . ' ' . PlanText::inline($currency) . ' minor units';
    }
}
