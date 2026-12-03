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
}
