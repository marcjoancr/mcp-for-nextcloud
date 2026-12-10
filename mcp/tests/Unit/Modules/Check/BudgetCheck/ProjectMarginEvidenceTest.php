<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Modules\Check\BudgetCheck\Reports\ProjectMarginEvidence;
use PHPUnit\Framework\TestCase;

final class ProjectMarginEvidenceTest extends TestCase {
    public function testAccountsForHistoricalLaborOnceUsingExactBookedExpenses(): void {
        $source = self::source();
        $result = ProjectMarginEvidence::assess($source, [
            ['expenseId' => 82, 'timeEntryIds' => [31, 30]],
        ]);

        self::assertSame(12000, $result['incomeMinor']);
        self::assertSame(3600, $result['expenseMinor']);
        self::assertSame(3100, $result['internalLaborMinor']);
        self::assertSame(8400, $result['marginMinor']);
        self::assertSame(2.75, $result['recordedHours']);
        self::assertSame([['expenseId' => 82, 'timeEntryIds' => [30, 31], 'costMinor' => 3100]], $result['laborAssignments']);
        self::assertSame([81], $result['revenueTransactionIds']);
    }

    public function testMissingOrRepeatedTimeAndCrossCurrencyPreventConfirmation(): void {
        foreach ([
            [self::source(), [['expenseId' => 82, 'timeEntryIds' => [30]]]],
            [self::source(), [['expenseId' => 82, 'timeEntryIds' => [30, 30, 31]]]],
            [self::source(), [['expenseId' => 81, 'timeEntryIds' => [30, 31]]]],
            [self::source('USD'), [['expenseId' => 82, 'timeEntryIds' => [30, 31]]]],
            [['ledger' => [], 'hours' => []] + self::source(), []],
        ] as [$source, $assignments]) {
            try {
                ProjectMarginEvidence::assess($source, $assignments);
                self::fail('Inconsistent coverage produced a margin.');
            } catch (\InvalidArgumentException $expected) {
                self::assertNotSame('', $expected->getMessage());
            }
        }
    }

    public function testFingerprintIsOrderIndependentAndChangesWhenAnAmountOrTimeChanges(): void {
        $source = self::source();
        $digest = ProjectMarginEvidence::fingerprint($source);
        $reordered = $source;
        $reordered['ledger'] = array_reverse($source['ledger']);
        $reordered['hours'] = array_reverse($source['hours']);
        self::assertSame($digest, ProjectMarginEvidence::fingerprint($reordered));

        $source['hours'][0]['hours'] = 1.75;
        self::assertNotSame($digest, ProjectMarginEvidence::fingerprint($source));
        $source = self::source();
        $source['ledger'][1]['amount']['minor'] = 3200;
        self::assertNotSame($digest, ProjectMarginEvidence::fingerprint($source));
    }

    private static function source(string $laborCurrency = 'EUR'): array {
        return [
            'linkId' => 6, 'linkRevision' => 2, 'workspaceId' => 8, 'projectId' => 9,
            'window' => ['from' => '2025-01-01', 'to' => '2025-01-31'], 'currencyCode' => 'EUR',
            'incomeMinor' => 12000, 'expenseMinor' => 3600,
            'ledger' => [
                ['id' => 81, 'version' => 4, 'bookingDate' => '2025-01-14', 'direction' => 'income', 'amount' => ['minor' => 12000, 'currency' => 'EUR']],
                ['id' => 82, 'version' => 1, 'bookingDate' => '2025-01-30', 'direction' => 'expense', 'amount' => ['minor' => 3100, 'currency' => $laborCurrency]],
                ['id' => 83, 'version' => 1, 'bookingDate' => '2025-01-30', 'direction' => 'expense', 'amount' => ['minor' => 500, 'currency' => 'EUR']],
            ],
            'hours' => [
                ['id' => 30, 'projectId' => 9, 'userId' => 'alice', 'date' => '2025-01-09', 'hours' => 1.5],
                ['id' => 31, 'projectId' => 9, 'userId' => 'alice', 'date' => '2025-01-10', 'hours' => 1.25],
            ],
        ];
    }
}
