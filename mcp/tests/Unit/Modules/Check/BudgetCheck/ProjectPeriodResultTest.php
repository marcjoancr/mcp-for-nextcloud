<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Modules\Check\BudgetCheck\Reports\ProjectPeriodResult;
use PHPUnit\Framework\TestCase;

final class ProjectPeriodResultTest extends TestCase {
    public function testSeparatesNativeBookedOutcomeFromUnverifiedMargin(): void {
        $totals = [
            'income' => ['minor' => 10000, 'currency' => 'EUR'],
            'expense' => ['minor' => 3000, 'currency' => 'EUR'],
            'netResult' => ['minor' => 7000, 'currency' => 'EUR'],
            'taxBasis' => 'net',
        ];
        $report = ProjectPeriodResult::read($totals, 'EUR', 4);
        self::assertSame('booked_workspace_result', $report['status']);
        self::assertSame($totals['netResult'], $report['netResult']);
        self::assertSame('net', $report['taxBasis']);
        self::assertNull($report['confirmedMargin']);
        self::assertContains('historical_internal_labor_cost_unverified', $report['missingMarginEvidence']);
    }

    public function testZeroWithoutBookedEvidenceIsDistinctFromABookedBreakEvenPeriod(): void {
        $zero = ['minor' => 0, 'currency' => 'EUR'];
        $totals = ['income' => $zero, 'expense' => $zero, 'netResult' => $zero];
        $empty = ProjectPeriodResult::read($totals, 'EUR', 0);
        self::assertSame('no_booked_activity', $empty['status']);
        self::assertNull($empty['netResult']);

        $matched = ['income' => ['minor' => 500, 'currency' => 'EUR'], 'expense' => ['minor' => 500, 'currency' => 'EUR'], 'netResult' => $zero];
        self::assertSame($zero, ProjectPeriodResult::read($matched, 'EUR', 2)['netResult']);
        $matched['expense']['currency'] = 'USD';
        self::assertSame('inconsistent_booked_totals', ProjectPeriodResult::read($matched, 'EUR', 2)['status']);
    }
}
