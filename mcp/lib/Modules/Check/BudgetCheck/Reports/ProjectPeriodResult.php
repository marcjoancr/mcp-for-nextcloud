<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

/** Presents exact native amounts for the linked workspace and the evidence still needed for a project margin. */
final class ProjectPeriodResult {
    public static function read(array $totals, string $currency, int $bookedCount): array {
        $base = [
            'scope' => 'linked_budgetcheck_workspace',
            'currencyCode' => $currency,
            'bookedCount' => $bookedCount,
            'taxBasis' => $totals['taxBasis'] ?? null,
            'confirmedMargin' => null,
            'missingMarginEvidence' => [
                'project_period_completeness_unverified',
                'historical_internal_labor_cost_unverified',
                'labor_cost_ledger_overlap_unverified',
                'project_revenue_attribution_unverified',
            ],
        ];
        $amounts = ['income' => null, 'expense' => null, 'netResult' => null];
        foreach (array_keys($amounts) as $field) {
            $amount = $totals[$field] ?? null;
            if (!is_array($amount) || ($amount['currency'] ?? null) !== $currency || !is_int($amount['minor'] ?? null)) {
                return ['status' => 'inconsistent_booked_totals'] + $base + array_fill_keys(array_keys($amounts), null);
            }
            $amounts[$field] = $amount;
        }
        $income = $amounts['income']['minor'];
        $expense = $amounts['expense']['minor'];
        if ($income < 0 || $expense < 0 || $income - $expense !== $amounts['netResult']['minor']
            || ($bookedCount === 0 && ($income !== 0 || $expense !== 0))) {
            return ['status' => 'inconsistent_booked_totals'] + $base + array_fill_keys(array_keys($amounts), null);
        }
        if ($bookedCount === 0) {
            return ['status' => 'no_booked_activity'] + $base + array_fill_keys(array_keys($amounts), null);
        }
        return ['status' => 'booked_workspace_result'] + $base + $amounts;
    }
}
