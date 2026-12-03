<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\NachweisCheck;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\NachweisCheck\Access\NachweisCheckAccess;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckNativeServices;
use OCA\Mcp\Modules\Check\NachweisCheck\NachweisCheckModule;
use OCA\Mcp\Modules\Check\NachweisCheck\NachweisCheckToolCatalog;
use OCA\Mcp\Modules\Check\NachweisCheck\Reading\NachweisCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class NachweisCheckModuleTest extends TestCase {
	public function testProjectReadUsesNativeAppAndProjectAclAndReturnsNarrowProjection(): void {
		[$module, $native] = $this->fixture();

		$result = $module->call('nachweischeck_read_project', ['projectId' => 17], 'alice')['structuredContent'];

		self::assertSame([
			'project' => [
				'id' => 17,
				'name' => 'Community archive',
				'state' => 'active',
				'funderName' => 'Public funder',
				'fundingStart' => '2026-01-01',
				'fundingEnd' => '2026-12-31',
			],
		], $result);
		self::assertSame([['app', 'alice'], ['project', 17, 'alice']], $native->permissionCalls);
		self::assertSame(1, $native->projectGets);
	}

	public function testProjectOutsideNativeAclIsNotRead(): void {
		[$module, $native] = $this->fixture(projectVisible: false);

		try {
			$module->call('nachweischeck_read_project', ['projectId' => 18], 'alice');
			self::fail('A project outside native NachweisCheck ACL must be hidden.');
		} catch (ToolFailure $failure) {
			self::assertSame(ToolFailure::NOT_FOUND, $failure->getMessage());
		}

		self::assertSame(0, $native->projectGets);
	}

	public function testWorkPackageAndDeadlineReadsAreProjectScopedAndProjected(): void {
		[$module, $native] = $this->fixture();

		$packages = $module->call('nachweischeck_list_work_packages', ['projectId' => 17, 'limit' => 1], 'alice')['structuredContent'];
		$deadlines = $module->call('nachweischeck_list_deadlines', ['projectId' => 17, 'limit' => 1], 'alice')['structuredContent'];

		self::assertSame([['id' => 5, 'code' => 'WP-1', 'title' => 'Interviews', 'state' => 'active', 'startDate' => '2026-02-01', 'endDate' => '2026-04-30']], $packages['workPackages']);
		self::assertSame([['id' => 9, 'kind' => 'final_report', 'dueDate' => '2026-12-31']], $deadlines['deadlines']);
		self::assertSame(1, $packages['limit']);
		self::assertSame(0, $packages['offset']);
		self::assertTrue($packages['hasMore']);
		self::assertSame(1, $deadlines['limit']);
		self::assertSame(0, $deadlines['offset']);
		self::assertTrue($deadlines['hasMore']);
		self::assertSame([['app', 'alice'], ['project', 17, 'alice'], ['app', 'alice'], ['project', 17, 'alice']], $native->permissionCalls);
	}

	public function testWorkPackageAndDeadlinePagesAreBoundedAndCanContinue(): void {
		[$module] = $this->fixture();

		$packages = $module->call('nachweischeck_list_work_packages', ['projectId' => 17, 'limit' => 1, 'offset' => 1], 'alice')['structuredContent'];
		$deadlines = $module->call('nachweischeck_list_deadlines', ['projectId' => 17, 'limit' => 1, 'offset' => 1], 'alice')['structuredContent'];

		self::assertSame([['id' => 6, 'code' => 'WP-2', 'title' => 'Analysis', 'state' => 'active', 'startDate' => '2026-05-01', 'endDate' => '2026-08-31']], $packages['workPackages']);
		self::assertSame(1, $packages['offset']);
		self::assertSame(1, $packages['limit']);
		self::assertTrue($packages['hasMore']);
		self::assertSame([['id' => 10, 'kind' => 'interim_report', 'dueDate' => '2026-06-30']], $deadlines['deadlines']);
		self::assertSame(1, $deadlines['offset']);
		self::assertSame(1, $deadlines['limit']);
		self::assertTrue($deadlines['hasMore']);
	}

	public function testAbsentOrUnsupportedAppDoesNotResolveOptionalNativeServices(): void {
		[$module, $native] = $this->fixture(appVersion: '0.4.2');

		self::assertFalse($module->permits('alice'));
		self::assertSame([], $native->resolvedClasses);
	}

	public function testCatalogIsAppQualifiedAndEveryReadStartsDenied(): void {
		[$module] = $this->fixture();

		self::assertSame([
			'nachweischeck_read_project',
			'nachweischeck_list_work_packages',
			'nachweischeck_list_deadlines',
		], array_column($module->definitions(), 'name'));
		foreach ($module->definitions() as $definition) {
			self::assertSame('nachweischeck', $definition['module']);
			self::assertSame('nachweischeck', $definition['app']);
			self::assertFalse(GrantPolicy::defaultGranted('nachweischeck', $definition['operation']));
		}
	}

	/** @return array{NachweisCheckModule, NachweisCheckTestServices} */
	private function fixture(bool $projectVisible = true, string $appVersion = NachweisCheckNativeServices::VERSION): array {
		$user = $this->createStub(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$user->method('isEnabled')->willReturn(true);
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($user);
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$apps->method('getAppVersion')->willReturn($appVersion);

		$native = new NachweisCheckTestServices($projectVisible);
		$services = new NachweisCheckNativeServices($native->resolve(...));
		$access = new NachweisCheckAccess($apps, $users, $services);
		$reader = new NachweisCheckReader($access, $services);
		$factories = [];
		foreach (NachweisCheckToolCatalog::classes() as $toolClass) {
			$factories[$toolClass::definition()->name] = static fn () => new $toolClass($reader);
		}

		return [new NachweisCheckModule($factories, $access), $native];
	}
}

final class NachweisCheckTestServices {
	public array $permissionCalls = [];
	public array $resolvedClasses = [];
	public int $projectGets = 0;
	private object $permissions;
	private object $project;
	private object $workPackages;
	private object $deadlines;

	public function __construct(bool $projectVisible) {
		$this->permissions = new class($this, $projectVisible) {
			public function __construct(private NachweisCheckTestServices $owner, private bool $projectVisible) {}
			public function requireAppAccess(IUser $user): void {
				$this->owner->permissionCalls[] = ['app', $user->getUID()];
			}
			public function requireView(int $projectId, string $uid): void {
				$this->owner->permissionCalls[] = ['project', $projectId, $uid];
				if (!$this->projectVisible || $uid !== 'alice' || $projectId !== 17) {
					throw new ToolFailure(ToolFailure::NOT_FOUND);
				}
			}
		};
		$this->project = new class($this) {
			public function __construct(private NachweisCheckTestServices $owner) {}
			public function getOrFail(int $projectId): object {
				$this->owner->projectGets++;
				return new class {
					public function getId(): int { return 17; }
					public function getName(): string { return 'Community archive'; }
					public function getState(): string { return 'active'; }
					public function getFunderName(): string { return 'Public funder'; }
					public function getBewStart(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-01-01'); }
					public function getBewEnd(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-12-31'); }
				};
			}
		};
		$this->workPackages = new class {
			public function findByProject(int $projectId): array {
				return [new class {
					public function getId(): int { return 5; }
					public function getCode(): string { return 'WP-1'; }
					public function getTitle(): string { return 'Interviews'; }
					public function getState(): string { return 'active'; }
					public function getStartDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-02-01'); }
					public function getEndDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-04-30'); }
					public function getOwnerUid(): string { throw new \LogicException('Owner UID must not be projected.'); }
				}, new class {
					public function getId(): int { return 6; }
					public function getCode(): string { return 'WP-2'; }
					public function getTitle(): string { return 'Analysis'; }
					public function getState(): string { return 'active'; }
					public function getStartDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-05-01'); }
					public function getEndDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-08-31'); }
				}, new class {
					public function getId(): int { return 7; }
					public function getCode(): string { return 'WP-3'; }
					public function getTitle(): string { return 'Reporting'; }
					public function getState(): string { return 'active'; }
					public function getStartDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-09-01'); }
					public function getEndDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-12-31'); }
				}];
			}
		};
		$this->deadlines = new class {
			public function forProject(int $projectId): array {
				return [new class {
					public function getId(): int { return 9; }
					public function getKind(): string { return 'final_report'; }
					public function getDueDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-12-31'); }
					public function getNotifiedAt(): ?\DateTimeImmutable { throw new \LogicException('Notification audit must not be projected.'); }
				}, new class {
					public function getId(): int { return 10; }
					public function getKind(): string { return 'interim_report'; }
					public function getDueDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-06-30'); }
				}, new class {
					public function getId(): int { return 11; }
					public function getKind(): string { return 'final_report'; }
					public function getDueDate(): ?\DateTimeImmutable { return new \DateTimeImmutable('2026-12-31'); }
				}];
			}
		};
	}

	public function resolve(string $class): object {
		$this->resolvedClasses[] = $class;
		return match ($class) {
			'OCA\\NachweisCheck\\Service\\PermissionService' => $this->permissions,
			'OCA\\NachweisCheck\\Service\\ProjectService' => $this->project,
			'OCA\\NachweisCheck\\Db\\WorkPackageMapper' => $this->workPackages,
			'OCA\\NachweisCheck\\Service\\DeadlineService' => $this->deadlines,
			default => throw new \LogicException('Unexpected NachweisCheck service: ' . $class),
		};
	}
}
