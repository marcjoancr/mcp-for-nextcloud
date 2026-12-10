<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ExpenseSplitPlanRenderer {
    public function split(array $plan): ?string {
        $target = $plan['target'] ?? [];
        if (!isset($target['transactionId'], $target['title'], $target['currencyCode'], $target['payerId'], $target['amountMinor'], $target['allocations'])) {
            return null;
        }
        $lines = [
            'Classify existing expense ' . PlanText::quoted($target['title']) . ' (ID ' . PlanText::inline((string)$target['transactionId']) . ').',
            'Payer · ' . PlanText::quoted($target['payerId']) . ' · ' . PlanText::inline($target['scope']),
            'Total · ' . $target['amountMinor'] . ' ' . PlanText::inline($target['currencyCode']) . ' minor units',
        ];
        foreach ($target['allocations'] as $allocation) {
            $line = PlanText::quoted($allocation['beneficiaryId']) . ' · ' . PlanText::inline($allocation['kind'])
                . ' · ' . $allocation['amountMinor'] . ' minor units';
            if ($allocation['includedInExistingDebtId'] !== null) {
                $line .= ' · included in opening debt ' . $allocation['includedInExistingDebtId']
                    . ' in workspace ' . $allocation['debtWorkspaceId'];
            } elseif ($allocation['beneficiaryId'] !== $target['payerId']) {
                $line .= ' · creates an internal obligation';
            }
            $lines[] = $line;
        }
        return implode("\n\n", $lines);
    }

    public function opening(array $plan): ?string {
        $target = $plan['target'] ?? [];
        if (!isset($target['debtId'], $target['workspaceId'], $target['amountMinor'], $target['currencyCode'], $plan['after']['reason'])) {
            return null;
        }
        return implode("\n\n", [
            'Designate debt ' . $target['debtId'] . ' in workspace ' . $target['workspaceId'] . ' as an opening balance.',
            'Existing principal · ' . $target['amountMinor'] . ' ' . PlanText::inline($target['currencyCode']) . ' minor units.',
            'Review reason · ' . PlanText::quoted($plan['after']['reason']),
        ]);
    }
}
