<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class BudgetCheckReaderTest extends TestCase {
    public function testTransactionQueryUsesTheAuthenticatedMemberAndReturnsSelectedFields(): void {
        $service = new class {
            public array $calls = [];
            public function getForUser(int $id, string $uid): array {
                $this->calls[] = [$id, $uid];
                return ['id' => $id, 'currencyCode' => 'EUR'];
            }
            public function listForWorkspace(int $id, string $uid, array $filters, array $workspace): array {
                $this->calls[] = [$id, $uid, $filters, $workspace];
                return ['total' => 1, 'items' => [['id' => 8, 'isPlanned' => true, 'notes' => 'private']], 'window' => ['from' => $filters['from'], 'to' => $filters['to']], 'analytics' => ['private']];
            }
        };
        $reader = $this->reader($service);
        $result = $reader->listTransactions(['workspaceId' => 4, 'from' => '2026-03-01', 'to' => '2026-03-31', 'limit' => 25], 'account');
        self::assertSame([
            [4, 'account'],
            [4, 'account', ['from' => '2026-03-01', 'to' => '2026-03-31', 'limit' => 25, 'offset' => 0], ['id' => 4, 'currencyCode' => 'EUR']],
        ], $service->calls);
        self::assertSame([['id' => 8, 'isPlanned' => true]], $result['transactions']);
        self::assertArrayNotHasKey('analytics', $result);
    }

    public function testPeriodCannotSpanMoreThanOneYear(): void {
        $this->expectException(\InvalidArgumentException::class);
        $this->reader(new \stdClass())->listTransactions(['workspaceId' => 4, 'from' => '2024-01-01', 'to' => '2026-01-01'], 'account');
    }

    public function testForecastDelegatesToNativeWorkspaceAndSelectsFinancialSummaryFields(): void {
        $service = new class {
            public array $calls = [];
            public function monthForecast(int $workspaceId, string $uid): array {
                $this->calls[] = [$workspaceId, $uid];
                return [
                    'yearMonth' => '2026-12', 'elapsedDays' => 4, 'daysInMonth' => 31,
                    'mtd' => ['income' => ['minor' => 1], 'expense' => ['minor' => 2], 'specialExpense' => ['minor' => 3]],
                    'scheduledRemainder' => ['expense' => ['minor' => 4], 'income' => ['minor' => 5]],
                    'projected' => ['expense' => ['minor' => 6], 'income' => ['minor' => 7], 'netResult' => ['minor' => 1]],
                    'budget' => ['plannedTotal' => ['minor' => 8], 'actualTotal' => ['minor' => 2], 'projectedConsumptionRatio' => 0.75],
                    'method' => 'native-linear-plus-scheduled', 'dataSufficient' => true,
                    'transactions' => ['secret'],
                ];
            }
        };
        $reader = $this->reader($service);
        $native = new BudgetCheckNativeServices(static function (string $name) use ($service): object {
            if (str_ends_with($name, '\\AccessControlService')) {
                return new class { public function canUseApp(string $uid): bool { return $uid === 'account'; } };
            }
            if (str_ends_with($name, '\\AnalyticsService')) { return $service; }
            return new \stdClass();
        });
        $reader = new BudgetCheckReader($this->access($native), $native);
        $result = $reader->readForecast(['workspaceId' => 4], 'account');
        self::assertSame([[4, 'account']], $service->calls);
        self::assertSame(31, $result['daysInMonth']);
        self::assertArrayNotHasKey('transactions', $result);
    }

    public function testProjectSummaryUsesOnlyAuthorizedBudgetWorkspaceId(): void {
        $service = new class {
            public array $calls = [];
            public function projectPeriod(int $workspaceId, string $uid, ?string $month): array {
                $this->calls[] = [$workspaceId, $uid, $month];
                return [
                    'workspace' => ['id' => 14, 'name' => 'Budget workspace', 'type' => 'project', 'role' => 'manager', 'currencyCode' => 'EUR', 'projectStartDate' => '2026-01-01', 'projectEndDate' => '2026-12-31', 'projectTotalCapMinor' => 10000, 'private' => 'secret'],
                    'yearMonth' => '2026-05', 'window' => ['from' => '2026-05-01', 'to' => '2026-05-31'],
                    'monthLedger' => ['transactionCount' => 2, 'hasIncomeOrExpense' => true],
                    'totals' => ['expense' => ['minor' => 200], 'income' => ['minor' => 300], 'netResult' => ['minor' => 100]],
                    'allTime' => ['expense' => ['minor' => 500], 'income' => ['minor' => 800], 'cap' => ['minor' => 10000], 'remainingHeadroom' => ['minor' => 9500]],
                    'warnings' => [], 'specials' => [['title' => 'unrequested']],
                ];
            }
        };
        $reader = $this->reader($service);
        $result = $reader->readProjectSummary(['workspaceId' => 14, 'yearMonth' => '2026-05'], 'account');
        self::assertSame([[14, 'account', '2026-05']], $service->calls);
        self::assertSame('project', $result['workspace']['type']);
        self::assertArrayNotHasKey('private', $result['workspace']);
        self::assertArrayNotHasKey('specials', $result);
    }

    public function testOperationalSummaryResolvesBothExplicitIdsForTheSameActor(): void {
        $reader = $this->reader(new class {
            public function projectPeriod(int $id, string $uid, ?string $month): array {
                TestCase::assertSame([14, 'account', '2026-05'], [$id, $uid, $month]);
                return ['workspace' => ['id' => $id, 'name' => 'Budget ledger', 'currencyCode' => 'USD'],
                    'yearMonth' => $month, 'window' => null, 'monthLedger' => [], 'totals' => ['expense' => ['minor' => 42]],
                    'allTime' => [], 'warnings' => []];
            }
        });
        $tool = new \OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadProjectOperations($reader,
            static function (string $uid, int $id): array {
                self::assertSame(['account', 99], [$uid, $id]);
                return ['project' => ['id' => $id, 'name' => 'Project', 'status' => 'active'], 'budget' => ['used_hours' => 5]];
            });
        self::assertSame(['projectcheck' => ['read']], $tool::definition()->toArray()['grantAllOf']);
        $result = $tool->execute(['workspaceId' => 14, 'projectId' => 99, 'yearMonth' => '2026-05'],
            new \OCA\Mcp\Mcp\Tools\ToolContext('account'))['structuredContent'];
        self::assertSame(99, $result['projectcheck']['project']['id']);
        self::assertSame(14, $result['budgetcheck']['workspace']['id']);
        self::assertSame(5, $result['projectcheck']['budget']['used_hours']);
        self::assertSame(42, $result['budgetcheck']['totals']['expense']['minor']);
    }

    public function testIncompatibleVersionDoesNotResolveNativeServices(): void {
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $this->reader(new \stdClass(), '1.6.2')->listWorkspaces([], 'account');
    }

    private function reader(object $service, string $version = '1.6.1'): BudgetCheckReader {
        $apps = $this->createMock(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('isInstalled')->willReturn(true);
        $apps->method('getAppVersion')->with('budgetcheck')->willReturn($version);
        $user = $this->createMock(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createMock(IUserManager::class);
        $users->method('get')->with('account')->willReturn($user);
        $native = new BudgetCheckNativeServices(static function (string $name) use ($service, $version): object {
            self::assertSame('1.6.1', $version);
            if (str_ends_with($name, '\AccessControlService')) {
                return new class {
                    public function canUseApp(string $uid): bool {
                        return $uid === 'account';
                    }
                };
            }
            return $service;
        });
        return new BudgetCheckReader(new BudgetCheckAccess($apps, $users, $native), $native);
    }

    private function access(BudgetCheckNativeServices $native): BudgetCheckAccess {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('isInstalled')->willReturn(true);
        $apps->method('getAppVersion')->willReturn('1.6.1');
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        return new BudgetCheckAccess($apps, $users, $native);
    }
}
