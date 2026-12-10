<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

final class ProjectMarginEvidence {
    public static function assess(array $source, array $assignments): array {
        $transactions = self::indexed($source['ledger']);
        if ($transactions === []) {
            throw new \InvalidArgumentException('At least one native booked transaction is required for a confirmed margin.');
        }
        $hours = self::indexed($source['hours']);
        $income = $expense = 0;
        $incomeIds = $expenseIds = [];
        foreach ($transactions as $id => $row) {
            $amount = $row['amount']['minor'] ?? null;
            if (!is_int($amount) || $amount < 0 || ($row['amount']['currency'] ?? null) !== $source['currencyCode']
                || !in_array($row['direction'], ['income', 'expense'], true)) {
                throw new \InvalidArgumentException('Booked rows must have exact nonnegative amounts in the workspace currency.');
            }
            if ($row['direction'] === 'income') {
                $income = self::add($income, $amount);
                $incomeIds[] = $id;
            } else {
                $expense = self::add($expense, $amount);
                $expenseIds[] = $id;
            }
        }
        if ($income !== $source['incomeMinor'] || $expense !== $source['expenseMinor']) {
            throw new \InvalidArgumentException('The booked rows do not reconcile to the native period totals.');
        }

        $usedExpenses = $usedHours = [];
        $labor = 0;
        foreach ($assignments as $assignment) {
            $id = $assignment['expenseId'];
            $row = $transactions[$id] ?? null;
            if (($row['direction'] ?? null) !== 'expense' || isset($usedExpenses[$id]) || $assignment['timeEntryIds'] === []) {
                throw new \InvalidArgumentException('Assign each labor booking once using an exact booked expense and at least one time entry.');
            }
            $ids = $assignment['timeEntryIds'];
            foreach ($ids as $timeId) {
                if (!isset($hours[$timeId]) || isset($usedHours[$timeId])) {
                    throw new \InvalidArgumentException('Each assigned time entry must belong to this period and appear once.');
                }
                $usedHours[$timeId] = true;
            }
            sort($ids, SORT_NUMERIC);
            $cost = $row['amount']['minor'];
            $labor = self::add($labor, $cost);
            $usedExpenses[$id] = ['expenseId' => $id, 'timeEntryIds' => $ids, 'costMinor' => $cost];
        }
        if (count($hours) !== count($usedHours)) {
            throw new \InvalidArgumentException('Every native time entry in the period needs a reviewed internal labor allocation.');
        }
        ksort($usedExpenses, SORT_NUMERIC);
        return [
            'currencyCode' => $source['currencyCode'],
            'incomeMinor' => $income,
            'expenseMinor' => $expense,
            'internalLaborMinor' => $labor,
            'otherExpenseMinor' => $expense - $labor,
            'marginMinor' => $income - $expense,
            'revenueTransactionIds' => $incomeIds,
            'expenseTransactionIds' => $expenseIds,
            'timeEntryCount' => count($hours),
            'recordedHours' => (float)array_sum(array_column($hours, 'hours')),
            'internalLaborBasis' => 'reviewed_booked_expenses',
            'laborAssignments' => array_values($usedExpenses),
        ];
    }

    public static function fingerprint(array $source): string {
        $ledger = [];
        foreach (self::indexed($source['ledger']) as $row) {
            $ledger[] = [
                $row['id'], $row['version'], $row['bookingDate'], $row['direction'],
                $row['amount']['minor'], $row['amount']['currency'],
            ];
        }
        $hours = [];
        foreach (self::indexed($source['hours']) as $row) {
            if ($row['projectId'] !== $source['projectId'] || !is_float($row['hours']) || !is_finite($row['hours']) || $row['hours'] <= 0) {
                throw new \InvalidArgumentException('The time source contains an invalid entry.');
            }
            $hours[] = [$row['id'], $row['date'], $row['userId'], $row['hours']];
        }
        return hash('sha256', json_encode([
            1, $source['linkId'], $source['linkRevision'], $source['workspaceId'], $source['projectId'],
            $source['window']['from'], $source['window']['to'], $source['currencyCode'], $source['taxBasis'] ?? null,
            $source['incomeMinor'], $source['expenseMinor'], $ledger, $hours,
        ], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function indexed(array $rows): array {
        $result = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            if (!is_int($id) || $id < 1 || isset($result[$id])) {
                throw new \InvalidArgumentException('Period sources must contain unique native IDs.');
            }
            $result[$id] = $row;
        }
        ksort($result, SORT_NUMERIC);
        return $result;
    }

    private static function add(int $first, int $second): int {
        if ($second > PHP_INT_MAX - $first) {
            throw new \InvalidArgumentException('The total exceeds the supported money range.');
        }
        return $first + $second;
    }
}
