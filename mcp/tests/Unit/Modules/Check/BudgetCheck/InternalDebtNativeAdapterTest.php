<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Migration\Version003000Date20261208000000;
use OCA\Mcp\Migration\Version003000Date20261208001000;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckDebtAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtOperations;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtStore;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class InternalDebtNativeAdapterTest extends TestCase {
    public function testDebtListingReadsTheNativeDomainAndDoesNotUseLegacyRowsAsLiveState(): void {
        $fixture = new SqliteDatabase($this, [
            new Version002700Date20261107000000(),
            new Version003000Date20261208000000(),
            new Version003000Date20261208001000(),
        ]);
        $db = $fixture->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $service = new class {
            public array $calls = [];
            public function supportsInternalDebts(): bool { return true; }
            public function listForWorkspace(int $workspaceId, string $uid, ?string $status = null, int $afterId = 0, int $limit = 30): array {
                $this->calls[] = [$workspaceId, $uid, $status, $afterId, $limit];
                return ['items' => [['id' => 41, 'title' => 'Native record', 'amountMinor' => 800]], 'nextAfterId' => null];
            }
        };
        $native = new BudgetCheckNativeServices(static function (string $name) use ($service): object {
            if (str_ends_with($name, '\\InternalDebtService')) return $service;
            if (str_ends_with($name, '\\AccessControlService')) return new class {
                public function canUseApp(string $uid): bool { return true; }
                public function forgetPrivacyModeCache(int $id): void {}
            };
            if (str_ends_with($name, '\\WorkspaceService')) return new class {
                public function getForUser(int $id, string $uid): array {
                    return ['id' => $id, 'name' => 'Home', 'role' => 'manager', 'isActive' => true,
                        'isClosed' => false, 'createdBy' => 'manager', 'createdAt' => '2026-01-01 00:00:00',
                        'currencyCode' => 'EUR', 'currencyDecimals' => 2];
                }
            };
            return new \stdClass();
        });
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('isInstalled')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(BudgetCheckNativeServices::VERSION);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $access = new BudgetCheckDebtAccess(new BudgetCheckAccess($apps, $users, $native), $native);
        $ops = new InternalDebtOperations($access, new InternalDebtStore($db, $clock), $db, static function (): void {});

        $result = $ops->list(['workspaceId' => 7, 'status' => 'open', 'afterId' => 20, 'limit' => 15], 'manager');

        self::assertSame([['id' => 41, 'title' => 'Native record', 'amountMinor' => 800]], $result['debts']);
        self::assertNull($result['nextAfterId']);
        self::assertSame([[7, 'manager', 'open', 20, 15]], $service->calls);
        self::assertSame([], $fixture->rows('mcp_bc_debts'));
    }
}
