<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\CareCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\CareCheck\Access\CareCheckAccess;
use OCA\Mcp\Modules\Check\CareCheck\CareCheckModule;
use OCA\Mcp\Modules\Check\CareCheck\CareCheckToolCatalog;
use OCA\Mcp\Modules\Check\CareCheck\Integration\CareCheckNativeServices;
use OCA\Mcp\Modules\Check\CareCheck\Reading\CareCheckReader;
use OCA\Mcp\Modules\Check\CareCheck\Writing\CareCheckCatalogTasks;
use OCA\Mcp\Modules\Check\CareCheck\Tools\CreateCatalogTask;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;

final class CareCheckModuleTest extends TestCase {
	use AssertsReadablePlans;

	public function testConfirmedCatalogTaskIsActiveForFutureVisitsAndReplaysOnce(): void {
		[$module, $native] = $this->fixture();
		$tool = 'carecheck_create_catalog_task';
		$args = ['code' => 'supply-check', 'label' => 'Check supplies', 'requiresQualification' => 'fachkraft'];
		$plan = $module->call($tool, $args, 'alice')['structuredContent'];
		$this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
		self::assertSame([], $native->catalog->tasks);
		$confirmed = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
		$native->staffAllowed = false;
		try {
			$module->call($tool, $confirmed, 'alice');
			self::fail('Native staff ACL must be checked again after the plan.');
		} catch (ToolFailure $failure) {
			self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
		}
		self::assertSame([], $native->catalog->tasks);
		$native->staffAllowed = true;

		$result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
		self::assertSame('supply-check', $native->catalog->tasks[1]->getCode());
		self::assertSame('Check supplies', $native->catalog->tasks[1]->getLabel());
		self::assertSame('fixed', $native->catalog->tasks[1]->getKind());
		self::assertSame(1, $native->catalog->tasks[1]->getActive());
		self::assertSame('fachkraft', $native->catalog->tasks[1]->getRequiresQual());
		self::assertSame(1, $result['taskCatalogId']);
		self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
		self::assertCount(1, $native->catalog->tasks);
		try {
			$module->call($tool, $args, 'alice');
			self::fail('A native catalogue code must not be created twice.');
		} catch (ToolFailure $failure) {
			self::assertSame(ToolFailure::CONFLICT, $failure->getMessage());
		}
	}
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
		$services = new CareCheckNativeServices($native->resolve(...), static fn (): object => new CareCheckTestTask());
		$access = new CareCheckAccess($apps, $users, $session, $services);
		$reader = new CareCheckReader($access, $services);
		$sqlite = new SqliteDatabase($this, [new \OCA\Mcp\Migration\Version002700Date20261107000000()]);
		$db = $sqlite->connection();
		$clock = $this->createStub(\OCP\AppFramework\Utility\ITimeFactory::class);
		$clock->method('getTime')->willReturn(1000);
		$states = new \OCA\Mcp\Mcp\Confirmation\PlanState((new InMemoryConfig())->mock($this));
		$journal = new \OCA\Mcp\Mcp\Operations\OperationJournal(new \OCA\Mcp\Db\OperationsMapper($db), $states, new \OCA\Mcp\OAuth\ConnectionContext(), $clock, new OperationActors());
		$writes = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
		$catalogTasks = new CareCheckCatalogTasks($access, $services);
		$locks = $this->createStub(ILockingProvider::class);
		$locks->method('isLocked')->willReturn(true);
		$catalogTaskLock = new \OCA\Mcp\Modules\Check\CareCheck\Writing\CareCheckCatalogTaskLock($locks);
		$factories = [];
		foreach (CareCheckToolCatalog::classes() as $toolClass) {
			$factories[$toolClass::definition()->name] = $toolClass === \OCA\Mcp\Modules\Check\CareCheck\Tools\CreateCatalogTask::class
				? static fn () => new CreateCatalogTask($writes, $catalogTasks, $catalogTaskLock)
				: static fn () => new $toolClass($reader);
		}

		return [new CareCheckModule($factories, $access), $native];
	}
}

final class CareCheckTestServices {
	public array $aclCalls = [];
	public bool $staffAllowed = true;
	public array $coverageCalls = [];
	public array $resolvedClasses = [];
	public CareCheckTestTaskCatalog $catalog;
	private object $acl;
	private object $tours;

	public function __construct(bool $appDoorAllows, bool $dispatchAllows) {
		$this->catalog = new CareCheckTestTaskCatalog();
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
				if (!$this->owner->staffAllowed) throw new \RuntimeException('native staff ACL denied');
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
			'OCA\CareCheck\Service\AclService' => $this->acl,
			'OCA\CareCheck\Service\TourService' => $this->tours,
			'OCA\CareCheck\Db\TaskCatalogMapper' => $this->catalog,
			default => throw new \LogicException('Unexpected CareCheck service: ' . $class),
		};
	}
}

final class CareCheckTestTaskCatalog {
	public array $tasks = [];
	public function findAll(): array { return array_values($this->tasks); }
	public function find(int $id): ?CareCheckTestTask { return $this->tasks[$id] ?? null; }
	public function insert(CareCheckTestTask $task): CareCheckTestTask {
		$task->setId(count($this->tasks) + 1);
		$this->tasks[$task->getId()] = $task;
		return $task;
	}
}

final class CareCheckTestTask {
	private int $id = 0;
	private string $code = '';
	private string $label = '';
	private ?string $icon = null;
	private string $kind = '';
	private int $active = 0;
	private ?string $qualification = null;
	public function setId(int $id): void { $this->id = $id; }
	public function getId(): int { return $this->id; }
	public function setCode(string $value): void { $this->code = $value; }
	public function getCode(): string { return $this->code; }
	public function setLabel(string $value): void { $this->label = $value; }
	public function getLabel(): string { return $this->label; }
	public function setIcon(?string $value): void { $this->icon = $value; }
	public function setKind(string $value): void { $this->kind = $value; }
	public function getKind(): string { return $this->kind; }
	public function setActive(int $active): void { $this->active = $active; }
	public function getActive(): int { return $this->active; }
	public function setRequiresQual(?string $value): void { $this->qualification = $value; }
	public function getRequiresQual(): ?string { return $this->qualification; }
}
