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
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\BudgetCheckDebtMigration;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtStore;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class BudgetCheckDebtMigrationTest extends TestCase {
    public function testDryRunIsReadOnlyAndApplyIsIdempotentAndVerified(): void {
        $fixture = new SqliteDatabase($this, [
            new Version002700Date20261107000000(),
            new Version003000Date20261208000000(),
            new Version003000Date20261208001000(),
        ]);
        $db = $fixture->connection();
        $db->method('tableExists')->willReturn(true);
        $qb = $db->getQueryBuilder();
        $qb->insert('mcp_bc_debts');
        foreach ([
            'workspace_id' => 7,
            'workspace_key' => hash('sha256', json_encode([7, 'manager', '2026-01-01 00:00:00'], JSON_THROW_ON_ERROR)),
            'title' => 'Advance', 'debtor_uid' => 'alex', 'creditor_uid' => 'sam', 'currency_code' => 'EUR',
            'currency_decimals' => 2, 'amount_minor' => 1000, 'settled_minor' => 0,
            'incurred_on' => '2026-12-01', 'created_by' => 'manager', 'created_at' => 1000,
        ] as $column => $value) {
            $qb->setValue($column, $qb->createNamedParameter($value, is_int($value) ? \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_INT : \OCP\DB\QueryBuilder\IQueryBuilder::PARAM_STR));
        }
        $qb->executeStatement();
        $service = new class {
            public array $imported = [];
            public function supportsInternalDebts(): bool { return true; }
            public function legacyImportStatus(int $workspaceId, string $uid, array $legacy): string {
                return isset($this->imported[$legacy['legacyId']]) ? 'alreadyMigrated' : 'ready';
            }
            public function importLegacy(int $workspaceId, string $uid, array $legacy): array {
                $this->imported[$legacy['legacyId']] = $legacy;
                return ['debt' => ['id' => 99], 'mapping' => ['legacyDebtId' => $legacy['legacyId'], 'nativeDebtId' => 99, 'settlements' => []]];
            }
            public function legacyImportMapping(int $workspaceId, string $uid, array $legacy): ?array {
                return ['legacyDebtId' => $legacy['legacyId'], 'nativeDebtId' => 99, 'settlements' => []];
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
        $clock = $this->createStub(ITimeFactory::class);
        $migration = new BudgetCheckDebtMigration(new InternalDebtStore($db, $clock), $access);

        self::assertSame(['ready' => 1, 'migrated' => 0, 'alreadyMigrated' => 0, 'needsReview' => 0, 'mappings' => []], $migration->run(7, 'manager', false));
        self::assertSame([], $service->imported);
        self::assertSame(1, count($fixture->rows('mcp_bc_debts')));
        self::assertSame(['ready' => 0, 'migrated' => 1, 'alreadyMigrated' => 0, 'needsReview' => 0,
            'mappings' => [['legacyDebtId' => 1, 'nativeDebtId' => 99, 'settlements' => []]]], $migration->run(7, 'manager', true));
        self::assertSame(['ready' => 0, 'migrated' => 0, 'alreadyMigrated' => 1, 'needsReview' => 0,
            'mappings' => [['legacyDebtId' => 1, 'nativeDebtId' => 99, 'settlements' => []]]], $migration->run(7, 'manager', true));
        self::assertCount(1, $service->imported);
        self::assertSame(1, count($fixture->rows('mcp_bc_debts')));
    }
}
