<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\SnackCheck;

use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\SnackCheck\Access\SnackCheckAccess;
use OCA\Mcp\Modules\Check\SnackCheck\Integration\SnackCheckNativeServices;
use OCA\Mcp\Modules\Check\SnackCheck\Reading\SnackCheckReader;
use OCA\Mcp\Modules\Check\SnackCheck\SnackCheckModule;
use OCA\Mcp\Modules\Check\SnackCheck\SnackCheckToolCatalog;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class SnackCheckModuleTest extends TestCase {
	public function testPublishesPersonalReadWithOnlyAnOptionalPageSize(): void {
		[$module] = $this->fixture();
		$definitions = [];
		foreach ($module->definitions() as $definition) {
			$definitions[$definition['name']] = ToolPublication::present($definition);
		}

		self::assertSame(['snackcheck_list_my_consumptions', 'snackcheck_list_default_site_items', 'snackcheck_record_own_consumption'], array_keys($definitions));
		$definition = $definitions['snackcheck_list_my_consumptions'];
		self::assertSame('snackcheck', $definition['module']);
		self::assertSame('snackcheck', $definition['app']);
		self::assertTrue($definition['annotations']['readOnlyHint']);
		self::assertSame(['limit'], array_keys($definition['inputSchema']['properties']));
		self::assertArrayNotHasKey('required', $definition['inputSchema']);
		self::assertFalse($definition['inputSchema']['additionalProperties']);
	}

	public function testListsOnlyOwnActorPersonalLinesWithoutPrivateReasonOrProxyData(): void {
		[$module, $native, $database] = $this->fixture();
		$result = $module->call('snackcheck_list_my_consumptions', ['limit' => 1], 'alice')['structuredContent'];

		self::assertSame([['periods', 'open']], $native->calls);
		self::assertSame(['label' => '2026-12', 'state' => 'open'], $result['period']);
		self::assertSame([[
			'item' => 'Expense', 'quantity' => 1, 'lineTotalCents' => -900, 'createdAt' => '2026-12-03T11:18:00+00:00',
		]], $result['items']);
		self::assertTrue($result['truncated']);
		self::assertSame(1, $database->queryCount);
		self::assertStringNotContainsString('Company hospitality', json_encode($result, JSON_THROW_ON_ERROR));
		self::assertStringNotContainsString('Private expense detail', json_encode($result, JSON_THROW_ON_ERROR));
		self::assertStringNotContainsString('proxy actor', json_encode($result, JSON_THROW_ON_ERROR));
		self::assertStringNotContainsString('actorUid', json_encode($result, JSON_THROW_ON_ERROR));
	}

	public function testListsOnlyActiveDefaultSiteItemsInOrder(): void {
		[$module, , $database] = $this->fixture();
		$database->dbal->executeStatement('CREATE TABLE snk_catalog_items (
			id INTEGER PRIMARY KEY, site_id INTEGER, active INTEGER, sort_order INTEGER, name TEXT, price_cents INTEGER, currency TEXT
		)');
		foreach ([[19, 7, 1, 0], [1, 8, 1, 2], [3, 7, 0, 0], [6, 7, 1, 1]] as [$id, $site, $active, $order]) {
			$database->dbal->insert('snk_catalog_items', [
				'id' => $id, 'site_id' => $site, 'active' => $active, 'sort_order' => $order,
				'name' => 'Coffee', 'price_cents' => 125, 'currency' => 'EUR',
			]);
		}

		$page = $module->call('snackcheck_list_default_site_items', ['limit' => 1], 'alice')['structuredContent'];
		self::assertSame(['id' => 7, 'name' => 'Default'], $page['site']);
		self::assertSame([['id' => 19, 'name' => 'Coffee', 'unitPriceCents' => 125, 'currency' => 'EUR']], $page['items']);
		self::assertSame(1, $page['nextOffset']);
		$next = $module->call('snackcheck_list_default_site_items', ['offset' => 1], 'alice')['structuredContent'];
		self::assertSame([6], array_column($next['items'], 'id'));
		self::assertNull($next['nextOffset']);
		$this->expectException(\InvalidArgumentException::class);
		$module->call('snackcheck_list_default_site_items', ['offset' => 10_001], 'alice');
	}

	public function testFallsBackToLatestClosedPeriodWithoutCreatingOne(): void {
		[$module, $native, $database] = $this->fixture(openPeriod: false);
		$result = $module->call('snackcheck_list_my_consumptions', [], 'alice')['structuredContent'];

		self::assertSame(['label' => '2026-11', 'state' => 'closed'], $result['period']);
		self::assertSame([['periods', 'open'], ['periods', 'closed']], $native->calls);
		self::assertSame(1, $database->queryCount);
	}

	public function testAppDoorDeniesBeforePeriodOrLedgerReads(): void {
		[$module, $native, $database] = $this->fixture(appDoor: false);

		$this->expectException(ToolFailure::class);
		try {
			$module->call('snackcheck_list_my_consumptions', [], 'alice');
		} finally {
			self::assertSame([], $native->calls);
			self::assertSame(0, $database->queryCount);
		}
	}

	public function testAppVersionAndEnabledStateGateModule(): void {
		[$old] = $this->fixture(version: '1.1.9');
		self::assertFalse($old->permits('alice'));
		[$disabled] = $this->fixture(enabled: false);
		self::assertFalse($disabled->permits('alice'));
	}

	public function testOutputIsCappedAndRejectsAnInvalidLimit(): void {
		[$module, , $database] = $this->fixture();
		for ($id = 100; $id < 160; ++$id) {
			$database->dbal->insert('snk_consumption_logs', [
				'id' => $id,
				'period_id' => 31,
				'user_id' => 'alice',
				'logged_by' => 'alice',
				'billing_bucket' => 'personal',
				'voided_at' => null,
				'item_name_snap' => 'Snack ' . $id,
				'qty' => 1,
				'line_total_cents' => 50,
				'created_at' => '2026-12-03T12:00:00+00:00',
			]);
		}
		$result = $module->call('snackcheck_list_my_consumptions', ['limit' => 500], 'alice')['structuredContent'];
		self::assertCount(50, $result['items']);
		self::assertTrue($result['truncated']);

		$this->expectException(\InvalidArgumentException::class);
		$module->call('snackcheck_list_my_consumptions', ['limit' => -1], 'alice');
	}

	/** @return array{SnackCheckModule, SnackCheckFakeServices, SqliteDatabase} */
	private function fixture(
		string $version = '1.2.0',
		bool $enabled = true,
		bool $appDoor = true,
		bool $openPeriod = true,
	): array {
		$apps = $this->createStub(IAppManager::class);
		$apps->method('getAppVersion')->willReturn($version);
		$apps->method('isEnabledForUser')->willReturn($enabled);
		$user = $this->createStub(IUser::class);
		$user->method('isEnabled')->willReturn($enabled);
		$user->method('getUID')->willReturn('alice');
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($user);

		$native = new SnackCheckFakeServices($appDoor, $openPeriod);
		$services = new SnackCheckNativeServices(static fn (string $class): object => $native->service($class));
		$access = new SnackCheckAccess($apps, $users, $services);
		$database = new SqliteDatabase($this, []);
		$database->dbal->executeStatement('CREATE TABLE snk_consumption_logs (
			id INTEGER PRIMARY KEY,
			period_id INTEGER NOT NULL,
			user_id TEXT NOT NULL,
			logged_by TEXT NOT NULL,
			billing_bucket TEXT NOT NULL,
			voided_at TEXT NULL,
			item_name_snap TEXT NOT NULL,
			qty INTEGER NOT NULL,
			line_total_cents INTEGER NOT NULL,
			created_at TEXT NOT NULL,
			expense_reason TEXT NULL,
			proxy_reason TEXT NULL,
			hosp_reason TEXT NULL,
			source TEXT NULL
		)');
		foreach ([
			[1, 31, 'alice', 'alice', 'personal', null, 'Coffee', 2, 340, '2026-12-03T11:15:00+00:00', null, null, null, 'self'],
			[2, 31, 'company', 'alice', 'company_hospitality', null, 'Company hospitality', 1, 0, '2026-12-03T11:16:00+00:00', null, null, 'Private hospitality reason', 'hospitality'],
			[3, 31, 'alice', 'manager', 'personal', null, 'Proxy-target item', 1, 180, '2026-12-03T11:17:00+00:00', null, 'proxy actor', null, 'admin_proxy'],
			[4, 31, 'alice', 'alice', 'personal', '2026-12-03T11:17:30+00:00', 'Voided item', 1, 180, '2026-12-03T11:17:30+00:00', null, null, null, 'self'],
			[5, 31, 'alice', 'alice', 'personal_credit', null, 'Expense', 1, -900, '2026-12-03T11:18:00+00:00', 'Private expense detail', null, null, 'self'],
			[6, 31, 'bob', 'alice', 'personal', null, 'Foreign user row', 1, 50, '2026-12-03T11:19:00+00:00', null, null, null, 'proxy'],
			[7, 30, 'alice', 'alice', 'personal', null, 'Prior period row', 1, 50, '2026-11-03T11:19:00+00:00', null, null, null, 'self'],
		] as $row) {
			$database->dbal->insert('snk_consumption_logs', [
				'id' => $row[0], 'period_id' => $row[1], 'user_id' => $row[2], 'logged_by' => $row[3],
				'billing_bucket' => $row[4], 'voided_at' => $row[5], 'item_name_snap' => $row[6], 'qty' => $row[7],
				'line_total_cents' => $row[8], 'created_at' => $row[9], 'expense_reason' => $row[10],
				'proxy_reason' => $row[11], 'hosp_reason' => $row[12], 'source' => $row[13],
			]);
		}
		$reader = new SnackCheckReader($access, $services, $database->connection());
		$factories = [];
		foreach (SnackCheckToolCatalog::classes() as $tool) {
			$factories[$tool::definition()->name] = $tool::definition()->operation === 'read'
				? static fn (): Tool => new $tool($reader)
				: static fn (): Tool => throw new \LogicException('Write factory unused');
		}
		$native->database = $database;
		return [new SnackCheckModule($factories, $access), $native, $database];
	}
}

final class SnackCheckFakeServices {
	public array $calls = [];
	public ?SqliteDatabase $database = null;

	public function __construct(public bool $appDoor = true, public bool $openPeriod = true) {}

	public function service(string $class): object {
		return match ($class) {
			'OCA\\SnackCheck\\Service\\AccessControlService' => new class($this) {
				public function __construct(private SnackCheckFakeServices $owner) {}
				public function canAccessApp(string $uid): bool { return $uid === 'alice' && $this->owner->appDoor; }
			},
			'OCA\\SnackCheck\\Db\\SiteMapper' => new class {
				public function findByCode(string $code): ?object { return $code === 'DEFAULT' ? $this : null; }
				public function getActive(): int { return 1; }
				public function getId(): int { return 7; }
				public function getName(): string { return 'Default'; }
			},
			'OCA\\SnackCheck\\Service\\PeriodService' => new class($this) {
				public function __construct(private SnackCheckFakeServices $owner) {}
				public function findOpen(): ?object {
					$this->owner->calls[] = ['periods', 'open'];
					return $this->owner->openPeriod ? new SnackCheckFakePeriod(31, '2026-12', 'open') : null;
				}
				public function findLatestClosed(): ?object {
					$this->owner->calls[] = ['periods', 'closed'];
					return new SnackCheckFakePeriod(30, '2026-11', 'closed');
				}
			},
			default => throw new \LogicException('Unexpected SnackCheck service: ' . $class),
		};
	}
}

final class SnackCheckFakePeriod {
	public function __construct(private int $id, private string $label, private string $state) {}
	public function getId(): int { return $this->id; }
	public function getLabel(): string { return $this->label; }
	public function getState(): string { return $this->state; }
}
