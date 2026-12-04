<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\CareCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CareCheck\Access\CareCheckAccess;
use OCA\Mcp\Modules\Check\CareCheck\CareCheckModule;
use OCA\Mcp\Modules\Check\CareCheck\CareCheckToolCatalog;
use OCA\Mcp\Modules\Check\CareCheck\Integration\CareCheckNativeServices;
use OCA\Mcp\Modules\Check\CareCheck\Reading\CareCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class CareCheckModuleTest extends TestCase {
	public function testPreparesAnUnassignedOperationalTaskForNativeStaff(): void {
		[$module, $native] = $this->fixture();
		$tool = 'carecheck_prepare_operational_task';
		$arguments = ['code' => 'supply-check', 'label' => ' Check supplies '];
		$result = $module->call($tool, $arguments, 'alice')['structuredContent'];
		self::assertSame(['code' => 'supply-check', 'label' => 'Check supplies'], $result['draft']);
		self::assertContains(['staff', 'uid:alice'], $native->aclCalls);
		self::assertSame([], $native->coverageCalls);
	}

	public function testReturnsOnlyAggregateCoverageForAuthenticatedDispatchActor(): void {
		[$module, $native] = $this->fixture();

		$result = $module->call('carecheck_read_coverage_summary', ['date' => '2026-12-04'], 'alice');

		self::assertSame([
			'date' => '2026-12-04',
			'tourCount' => 2,
			'stopCount' => 3,
			'reviewPendingCount' => 1,
		], $result['structuredContent']);
		self::assertSame([['app'], ['actor', null], ['dispatch', 'uid:alice']], $native->aclCalls);
		self::assertSame([['uid:alice', '2026-12-04']], $native->coverageCalls);
		self::assertStringNotContainsString('Private Patient', $result['content'][0]['text']);
		self::assertStringNotContainsString('worker-1', $result['content'][0]['text']);
		self::assertStringNotContainsString('Sensitive Street', $result['content'][0]['text']);
		self::assertStringNotContainsString('Sensitive notes', $result['content'][0]['text']);
	}

	public function testInvalidCalendarDateNeverReachesNativeCoverage(): void {
		[$module, $native] = $this->fixture();

		$this->expectException(\InvalidArgumentException::class);
		try {
			$module->call('carecheck_read_coverage_summary', ['date' => '2026-02-30'], 'alice');
		} finally {
			self::assertSame([], $native->coverageCalls);
		}
	}

	public function testYearZeroIsNotAcceptedAsCalendarDate(): void {
		[$module, $native] = $this->fixture();

		try {
			$module->call('carecheck_read_coverage_summary', ['date' => '0000-01-01'], 'alice');
			self::fail('A calendar date must use a year of at least 1.');
		} catch (\InvalidArgumentException) {
			self::assertSame([], $native->coverageCalls);
		}
	}

	public function testMcpActorMustMatchNativeSessionActor(): void {
		[$module, $native] = $this->fixture(sessionUid: 'bob');

		self::assertFalse($module->permits('alice'));
		self::assertSame([], $native->aclCalls);
		self::assertSame([], $native->resolvedClasses);
	}

	public function testNativeAppDoorAndDispatchAclAreRequiredBeforeCoverageRead(): void {
		[$appDoorDenied, $doorNative] = $this->fixture(appDoorAllows: false);
		self::assertFalse($appDoorDenied->permits('alice'));
		self::assertSame([], $doorNative->coverageCalls);

		[$dispatchDenied, $dispatchNative] = $this->fixture(dispatchAllows: false);
		try {
			$dispatchDenied->call('carecheck_read_coverage_summary', ['date' => '2026-12-04'], 'alice');
			self::fail('Actors outside native staff/team-lead dispatch scope must be denied.');
		} catch (ToolFailure $failure) {
			self::assertSame(ToolFailure::NOT_FOUND, $failure->getMessage());
		}
		self::assertSame([], $dispatchNative->coverageCalls);
	}

	/** @return array{CareCheckModule, CareCheckTestServices} */
	private function fixture(
		string $sessionUid = 'alice',
		bool $appDoorAllows = true,
		bool $dispatchAllows = true,
		string $appVersion = CareCheckNativeServices::VERSION,
	): array {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('isEnabled')->willReturn(true);
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturnCallback(static function (string $uid) use ($user): ?IUser {
			return $uid === 'alice' ? $user : null;
		});
		$sessionUser = $this->createStub(IUser::class);
		$sessionUser->method('getUID')->willReturn($sessionUid);
		$session = $this->createStub(IUserSession::class);
		$session->method('getUser')->willReturn($sessionUser);
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$apps->method('getAppVersion')->willReturn($appVersion);

		$native = new CareCheckTestServices($appDoorAllows, $dispatchAllows);
		$services = new CareCheckNativeServices($native->resolve(...));
		$access = new CareCheckAccess($apps, $users, $session, $services);
		$reader = new CareCheckReader($access, $services);
		$factories = [];
		foreach (CareCheckToolCatalog::classes() as $toolClass) {
			$factories[$toolClass::definition()->name] = static fn () => new $toolClass($reader);
		}

		return [new CareCheckModule($factories, $access), $native];
	}
}

final class CareCheckTestServices {
	public array $aclCalls = [];
	public array $coverageCalls = [];
	public array $resolvedClasses = [];
	private object $acl;
	private object $tours;

	public function __construct(bool $appDoorAllows, bool $dispatchAllows) {
		$this->acl = new class($this, $appDoorAllows, $dispatchAllows) {
			public function __construct(
				private CareCheckTestServices $owner,
				private bool $appDoorAllows,
				private bool $dispatchAllows,
			) {}
			public function assertAppAccess(): void {
				$this->owner->aclCalls[] = ['app'];
				if (!$this->appDoorAllows) {
					throw new \RuntimeException('native access door denied');
				}
			}
			public function actorRef(?string $deviceToken): string {
				$this->owner->aclCalls[] = ['actor', $deviceToken];
				return 'uid:alice';
			}
			public function assertStaff(string $actorRef): void {
				$this->owner->aclCalls[] = ['staff', $actorRef];
			}
			public function assertDispatch(string $actorRef): void {
				$this->owner->aclCalls[] = ['dispatch', $actorRef];
				if (!$this->dispatchAllows) {
					throw new \RuntimeException('native dispatch role denied');
				}
			}
		};
		$this->tours = new class($this) {
			public function __construct(private CareCheckTestServices $owner) {}
			public function coverage(string $actorRef, string $date): array {
				$this->owner->coverageCalls[] = [$actorRef, $date];
				return [
					[
						'id' => 14,
						'executorLabel' => 'worker-1',
						'stops' => [
							['clientName' => 'Private Patient', 'clientStreet' => 'Sensitive Street', 'locText' => 'Sensitive notes', 'status' => 'pending', 'reviewPending' => true],
							['clientName' => 'Private Patient 2', 'status' => 'done', 'reviewPending' => false],
						],
					],
					[
						'id' => 15,
						'executorLabel' => 'worker-2',
						'stops' => [
							['clientName' => 'Private Patient 3', 'status' => 'uncovered', 'reviewPending' => false],
						],
					],
				];
			}
		};
	}

	public function resolve(string $class): object {
		$this->resolvedClasses[] = $class;
		return match ($class) {
			'OCA\\CareCheck\\Service\\AclService' => $this->acl,
			'OCA\\CareCheck\\Service\\TourService' => $this->tours,
			default => throw new \LogicException('Unexpected CareCheck service: ' . $class),
		};
	}
}
