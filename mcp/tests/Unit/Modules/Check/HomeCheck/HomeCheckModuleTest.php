<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\HomeCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\HomeCheck\Access\HomeCheckAccess;
use OCA\Mcp\Modules\Check\HomeCheck\HomeCheckModule;
use OCA\Mcp\Modules\Check\HomeCheck\HomeCheckToolCatalog;
use OCA\Mcp\Modules\Check\HomeCheck\Integration\HomeCheckNativeServices;
use OCA\Mcp\Modules\Check\HomeCheck\Reading\HomeCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class HomeCheckModuleTest extends TestCase {
	use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

	public function testReordersOnlyOwnExistingLayoutAfterConfirmation(): void {
		[$module, $native] = $this->fixture();
		$list = $module->call('homecheck_list_own_layout', [], 'alice')['structuredContent'];
		self::assertSame(['files', 'fld_12345678'], array_column($list['items'], 'id'));
		self::assertSame([], $native->writes);
		$tool = 'homecheck_reorder_own_layout';
		$arguments = ['tileIds' => ['fld_12345678', 'files']];
		$plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
		$this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
		self::assertSame([], $native->writes);
		$confirmed = $arguments + [
			'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
		];
		$result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
		self::assertSame(['fld_12345678', 'files'], array_column($result['layout']['items'], 'id'));
		self::assertSame(['calendar'], $native->writes[0]['items'][0]['children']);
		self::assertSame(['contacts'], $native->writes[0]['hidden']);
		self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
		self::assertCount(1, $native->writes);
		$this->expectException(\InvalidArgumentException::class);
		$module->call($tool, ['tileIds' => ['files', 'files']], 'alice');
	}

	public function testReadsOnlyAuthenticatedUsersOwnNonMutatingLayoutSummary(): void {
		[$module, $native] = $this->fixture();

		$result = $module->call('homecheck_read_own_layout_summary', [], 'alice')['structuredContent'];

		self::assertSame([
			'appCount' => 12,
			'folderCount' => 2,
			'tileCount' => 9,
			'isDefaultLanding' => true,
			'hasPersonalLayout' => false,
		], $result);
		self::assertSame(['alice'], $native->uids);
		self::assertSame(['OCA\\HomeCheck\\Service\\LayoutService'], $native->resolvedClasses);
	}

	public function testDisabledOrUnsupportedHomeCheckDoesNotResolveOptionalNativeService(): void {
		[$module, $native] = $this->fixture(appVersion: '1.1.4');

		self::assertFalse($module->permits('alice'));
		self::assertSame([], $native->resolvedClasses);
	}

	public function testCatalogHasOnlyPersonalReadAndIsDeniedByDefault(): void {
		[$module] = $this->fixture();

		self::assertSame(['homecheck_read_own_layout_summary', 'homecheck_list_own_layout', 'homecheck_reorder_own_layout'], array_column($module->definitions(), 'name'));
		$definition = $module->definitions()[0];
		self::assertSame('homecheck', $definition['module']);
		self::assertSame('homecheck', $definition['app']);
		self::assertSame([], $definition['inputSchema']['properties']);
		self::assertSame('read', $definition['operation']);
	}

	public function testDisabledUserCannotReadTheirLayoutSummary(): void {
		[$module, $native] = $this->fixture(userEnabled: false);

		try {
			$module->call('homecheck_read_own_layout_summary', [], 'alice');
			self::fail('Disabled users must not be able to read a HomeCheck layout summary.');
		} catch (ToolFailure $failure) {
			self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
		}
		self::assertSame([], $native->resolvedClasses);
	}

	public function testAppDisabledForUserCannotReadTheirLayoutSummary(): void {
		[$module, $native] = $this->fixture(appEnabled: false);

		self::assertFalse($module->permits('alice'));
		self::assertSame([], $native->resolvedClasses);
	}

	public function testMismatchedSessionDoesNotReadAmbientNavigation(): void {
		[$module, $native] = $this->fixture(sessionMatches: false);

		self::assertFalse($module->permits('alice'));
		self::assertSame([], $native->resolvedClasses);
	}

	/** @return array{HomeCheckModule, HomeCheckTestServices} */
	private function fixture(
		bool $userEnabled = true,
		bool $appEnabled = true,
		string $appVersion = HomeCheckNativeServices::VERSION,
		bool $sessionMatches = true,
	): array {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('isEnabled')->willReturn($userEnabled);
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($user);
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn($appEnabled);
		$apps->method('getAppVersion')->willReturn($appVersion);

		$native = new HomeCheckTestServices();
		$services = new HomeCheckNativeServices($native->resolve(...));
		$sessionUser = $this->createStub(IUser::class);
		$sessionUser->method('getUID')->willReturn($sessionMatches ? 'alice' : 'bob');
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($sessionUser);
		$access = new HomeCheckAccess($apps, $users, $session);
		$reader = new HomeCheckReader($access, $services);
		$layout = new \OCA\Mcp\Modules\Check\HomeCheck\Reading\HomeCheckStoredLayout($access, $services);
		$changes = new \OCA\Mcp\Modules\Check\HomeCheck\Writing\HomeCheckLayoutOrder($layout, $access, $services);
		$clock = $this->createStub(\OCP\AppFramework\Utility\ITimeFactory::class);
		$clock->method('getTime')->willReturn(1000);
		$states = new \OCA\Mcp\Mcp\Confirmation\PlanState((new \OCA\Mcp\Tests\Unit\InMemoryConfig())->mock($this));
		$db = (new \OCA\Mcp\Tests\Unit\SqliteDatabase($this, [new \OCA\Mcp\Migration\Version002700Date20261107000000()]))->connection();
		$journal = new \OCA\Mcp\Mcp\Operations\OperationJournal(new \OCA\Mcp\Db\OperationsMapper($db), $states, new \OCA\Mcp\OAuth\ConnectionContext(), $clock, new \OCA\Mcp\Tests\Support\OperationActors());
		$writer = new \OCA\Mcp\Modules\Check\Execution\CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
		$factories = [
			'homecheck_read_own_layout_summary' => static fn () => new \OCA\Mcp\Modules\Check\HomeCheck\Tools\ReadOwnLayoutSummary($reader),
			'homecheck_list_own_layout' => static fn () => new \OCA\Mcp\Modules\Check\HomeCheck\Tools\ListOwnLayout($layout),
			'homecheck_reorder_own_layout' => static fn () => new \OCA\Mcp\Modules\Check\HomeCheck\Tools\ReorderOwnLayout($writer, $changes),
		];

		return [new HomeCheckModule($factories, $access), $native];
	}
}

final class HomeCheckTestServices {
	public array $resolvedClasses = [];
	public array $uids = [];
	private object $layout;
	public array $writes = [];
	public array $stored = [
		'version' => 1,
		'revision' => 3,
		'items' => [
			['type' => 'app', 'id' => 'files'],
			['type' => 'folder', 'id' => 'fld_12345678', 'name' => 'Schedule', 'children' => ['calendar']],
		],
		'hidden' => ['contacts'],
		'hiddenFolders' => [],
	];

	public function __construct() {
		$this->layout = new class($this) {
			public function __construct(private HomeCheckTestServices $owner) {}
			public function liveEntries(): array {
				return [['id' => 'files', 'name' => 'Files'], ['id' => 'calendar', 'name' => 'Calendar'], ['id' => 'contacts', 'name' => 'Contacts']];
			}
			public function saveForUser(string $uid, array $incoming): array {
				if ($uid !== 'alice' || $incoming['revision'] !== $this->owner->stored['revision']) {
					throw new \LogicException('Unbound request in fixture');
				}
				$incoming['revision']++;
				$this->owner->writes[] = $incoming;
				$this->owner->stored = $incoming;
				return ['layout' => $incoming, 'apporderSynced' => true];
			}
			public function summarizeForUser(string $uid): array {
				$this->owner->uids[] = $uid;
				return [
					'appCount' => 12,
					'folderCount' => 2,
					'tileCount' => 9,
					'isDefaultLanding' => true,
					'hasPersonalLayout' => false,
				];
			}
		};
	}

	public function resolve(string $class): object {
		$this->resolvedClasses[] = $class;
		return match ($class) {
			'OCA\\HomeCheck\\Service\\LayoutService' => $this->layout,
			'OCA\\HomeCheck\\Service\\LayoutWriteGuard' => new class($this) {
				public function __construct(private HomeCheckTestServices $owner) {}
				public function readRaw(string $uid): string { return json_encode($this->owner->stored, JSON_THROW_ON_ERROR); }
			},
			'OCA\\HomeCheck\\Service\\LayoutValidator' => new class {
				public function validate(array $input): array { return $input; }
			},
			'OCA\\HomeCheck\\Service\\LayoutMerger' => new class {
				public function merge(array $layout, array $entries): array { return $layout; }
			},
			default => throw new \LogicException('Unexpected HomeCheck service: ' . $class),
		};
	}
}
