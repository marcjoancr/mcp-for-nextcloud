<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtOperations;
use PHPUnit\Framework\TestCase;

/** Regression coverage for resource identity after debts moved to native BudgetCheck tables. */
final class InternalDebtOperationsTest extends TestCase {
    public function testJournalReferencesUseNativeDebtIds(): void {
        self::assertSame(['budgetcheck_native_debt_id' => 41], InternalDebtOperations::references(['debt' => ['id' => 41]]));
    }
}
