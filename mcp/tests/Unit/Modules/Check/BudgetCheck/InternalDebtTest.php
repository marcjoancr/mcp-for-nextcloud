<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebt;
use PHPUnit\Framework\TestCase;

final class InternalDebtTest extends TestCase {
    public function testPartialAndFullSettlementKeepExactMinorUnits(): void {
        $debt = new InternalDebt(12005, 0, '2026-12-01', false);
        self::assertSame('open', $debt->status());
        $paid = $debt->settle(3002, '2026-12-02');
        self::assertSame(3002, $paid->settledMinor);
        self::assertSame(9003, $paid->outstandingMinor());
        $closed = $paid->settle(9003, '2026-12-03');
        self::assertSame(0, $closed->outstandingMinor());
        self::assertSame('settled', $closed->status());
        $this->expectException(\InvalidArgumentException::class);
        $closed->settle(1, '2026-12-03');
    }

    public function testSettlementCannotExceedBalance(): void {
        $this->expectException(\InvalidArgumentException::class);
        (new InternalDebt(100, 25, '2026-12-01', false))->settle(76, '2026-12-02');
    }

    public function testSettlementCannotPrecedeDebt(): void {
        $this->expectException(\InvalidArgumentException::class);
        (new InternalDebt(100, 0, '2026-12-01', false))->settle(100, '2026-11-30');
    }

    public function testCancellationPreservesTheRecordAndClosesItForPayments(): void {
        $cancelled = (new InternalDebt(100, 0, '2026-12-01', false))->cancel();
        self::assertSame('cancelled', $cancelled->status());
        self::assertSame(0, $cancelled->outstandingMinor());
        $this->expectException(\InvalidArgumentException::class);
        $cancelled->settle(100, '2026-12-02');
    }

    public function testCancellationCannotEraseARecordedSettlement(): void {
        $this->expectException(\InvalidArgumentException::class);
        (new InternalDebt(100, 25, '2026-12-01', false))->cancel();
    }
}
