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

		self::assertSame(['homecheck_read_own_layout_summary'], array_column($module->definitions(), 'name'));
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
		$factories = [];
		foreach (HomeCheckToolCatalog::classes() as $toolClass) {
			$factories[$toolClass::definition()->name] = static fn () => new $toolClass($reader);
		}

		return [new HomeCheckModule($factories, $access), $native];
	}
}

final class HomeCheckTestServices {
	public array $resolvedClasses = [];
	public array $uids = [];
	private object $layout;

	public function __construct() {
		$this->layout = new class($this) {
			public function __construct(private HomeCheckTestServices $owner) {}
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
			default => throw new \LogicException('Unexpected HomeCheck service: ' . $class),
		};
	}
}
