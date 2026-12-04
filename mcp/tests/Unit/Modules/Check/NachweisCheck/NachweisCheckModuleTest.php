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
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\RecordOwnTime;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\RecordReceipt;
use OCA\Mcp\Modules\Check\NachweisCheck\Writing\NachweisCheckReceipts;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class NachweisCheckModuleTest extends TestCase {
	use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

	public function testBooksOnlyOwnTimeOnAnAuthorizedWorkPackageOnce(): void {
		[$module, $native] = $this->fixture();
		$tool = 'nachweischeck_record_own_time';
		$arguments = ['projectId' => 17, 'workPackageId' => 5, 'date' => '2026-03-04', 'minutes' => 90, 'note' => 'Synthetic fieldwork'];
		$plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
		self::assertSame([], $native->timeEntries);
		$confirmed = $arguments + [
			'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
		];
		$result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
		self::assertSame(['time_entry_id' => 31], $result['operation']['resource_refs']);
		self::assertSame(90, $result['timeEntry']['minutes']);
		self::assertArrayNotHasKey('rate', $result['timeEntry']);
		self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
		self::assertCount(1, $native->timeEntries);

		$native->mayBook = false;
		$this->expectExceptionMessage(ToolFailure::FORBIDDEN);
		$module->call($tool, $confirmed, 'alice');
	}

	public function testRecordsOrdinaryReceiptWithExactActivePlanSplitsAndReplayReceipt(): void {
		[$module, $native] = $this->fixture();
		$tool = 'nachweischeck_record_receipt';
		$arguments = [
			'projectId' => 17, 'vendor' => 'Archive Supplies', 'invoiceNo' => 'INV-17', 'invoiceDate' => '2026-03-04',
			'currency' => 'EUR', 'totalMinor' => 11900, 'taxMinor' => 1900, 'purpose' => 'Acid-free folders',
			'splits' => [['positionId' => 21, 'amountMinor' => 11900, 'note' => 'Archive work']],
		];
		$plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
		$this->assertEveryWriteToolHasAReadablePlan($module, [
			'nachweischeck_record_own_time' => ['project' => ['name' => 'Archive'], 'workPackage' => ['title' => 'Interviews'], 'after' => ['date' => '2026-03-04', 'minutes' => 90, 'note' => 'Synthetic fieldwork']],
			$tool => $plan,
		]);
		self::assertTrue(str_contains($module->renderPlan($tool, $plan), 'Possible duplicate'));
		self::assertSame([], $native->receiptCreates);
		$confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
		$result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
		self::assertSame(['project_id' => 17, 'receipt_id' => 44], $result['operation']['resource_refs']);
		self::assertTrue($result['receipt']['duplicateFlag']);
		self::assertSame('alice', $native->receiptCreates[0]['actor']);
		self::assertSame([['position_id' => 21, 'amount_minor' => 11900, 'note' => 'Archive work']], $native->receiptCreates[0]['splits']);
		self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
		self::assertCount(1, $native->receiptCreates);
	}

	public function testReceiptSplitMustEqualTotalExactly(): void {
		[$module, $native] = $this->fixture();
		$base = [
			'projectId' => 17, 'vendor' => 'Archive Supplies', 'invoiceDate' => '2026-03-04', 'currency' => 'EUR',
			'totalMinor' => 11900, 'taxMinor' => 1900, 'purpose' => 'Acid-free folders',
			'splits' => [['positionId' => 21, 'amountMinor' => 11900]],
		];
		$this->expectException(\InvalidArgumentException::class);
		$module->preview('nachweischeck_record_receipt', array_replace($base, ['splits' => [['positionId' => 21, 'amountMinor' => 11899]]]), 'alice');
		self::assertSame([], $native->receiptCreates);
	}

	public function testForeignCurrencyRequiresManualFxRate(): void {
		[$module] = $this->fixture();
		$this->expectException(\InvalidArgumentException::class);
		$module->preview('nachweischeck_record_receipt', [
			'projectId' => 17, 'vendor' => 'Archive Supplies', 'invoiceDate' => '2026-03-04', 'currency' => 'USD',
			'totalMinor' => 11900, 'taxMinor' => 1900, 'purpose' => 'Acid-free folders',
			'splits' => [['positionId' => 21, 'amountMinor' => 11900]],
		], 'alice');
	}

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

	public function testActiveFinancingPositionsGiveTheIdsNeededForReceipts(): void {
		[$module] = $this->fixture();
		$result = $module->call('nachweischeck_list_financing_positions', ['projectId' => 17], 'alice')['structuredContent'];
		self::assertSame(17, $result['projectId']);
		self::assertSame([['id' => 21, 'code' => 'A-1', 'title' => 'Archive costs']], $result['positions']);
		self::assertFalse($result['hasMore']);
	}

	public function testDossierReadinessProjectsOnlyNativeCheckCounts(): void {
		[$module] = $this->fixture();
		$result = $module->call('nachweischeck_read_dossier_readiness', ['projectId' => 17], 'alice')['structuredContent'];
		self::assertSame(['projectId' => 17, 'ready' => false, 'checks' => [
			['id' => 'no_active_plan', 'severity' => 'blocker', 'count' => 1],
		]], $result);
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
			'nachweischeck_read_dossier_readiness',
			'nachweischeck_list_financing_positions',
			'nachweischeck_record_own_time',
			'nachweischeck_record_receipt',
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
		$clock = $this->createStub(\OCP\AppFramework\Utility\ITimeFactory::class);
		$clock->method('getTime')->willReturn(1000);
		$states = new \OCA\Mcp\Mcp\Confirmation\PlanState((new \OCA\Mcp\Tests\Unit\InMemoryConfig())->mock($this));
		$db = (new \OCA\Mcp\Tests\Unit\SqliteDatabase($this, [new \OCA\Mcp\Migration\Version002700Date20261107000000()]))->connection();
		$journal = new \OCA\Mcp\Mcp\Operations\OperationJournal(new \OCA\Mcp\Db\OperationsMapper($db), $states, new \OCA\Mcp\OAuth\ConnectionContext(), $clock, new \OCA\Mcp\Tests\Support\OperationActors());
		$writer = new \OCA\Mcp\Modules\Check\Execution\CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
		$entries = new \OCA\Mcp\Modules\Check\NachweisCheck\Writing\NachweisCheckTimeEntries($access, $services);
		$receipts = new NachweisCheckReceipts($access, $services);
		$factories = [];
		foreach (NachweisCheckToolCatalog::classes() as $toolClass) {
			$factories[$toolClass::definition()->name] = match ($toolClass) {
				RecordOwnTime::class => static fn () => new $toolClass($writer, $entries),
				RecordReceipt::class => static fn () => new $toolClass($writer, $receipts),
				default => static fn () => new $toolClass($reader),
			};
		}

		return [new NachweisCheckModule($factories, $access), $native];
	}
}

final class NachweisCheckTestServices {
	public array $permissionCalls = [];
	public array $resolvedClasses = [];
	public int $projectGets = 0;
	public array $timeEntries = [];
	public array $receiptCreates = [];
	public bool $mayBook = true;
	public bool $possibleDuplicate = true;
	private object $permissions;
	private object $project;
	private object $workPackages;
	private object $deadlines;
	private object $finplans;

	public function __construct(bool $projectVisible) {
		$this->permissions = new class($this, $projectVisible) {
			public function __construct(private NachweisCheckTestServices $owner, private bool $projectVisible) {}
			public function requireAppAccess(IUser $user): void {
				$this->owner->permissionCalls[] = ['app', $user->getUID()];
			}
			public function requireBook(int $projectId, string $uid): void {
				if (!$this->owner->mayBook) {
					throw new ToolFailure(ToolFailure::FORBIDDEN);
				}
				$this->requireView($projectId, $uid);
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
		$this->finplans = new class {
			public function activeFor(int $projectId): object { return new class {
				public function getId(): int { return 12; }
				public function getVersion(): int { return 3; }
				public function getState(): string { return 'active'; }
			}; }
			public function positions(object $version): array { return [new class {
				public function getId(): int { return 21; }
				public function getCode(): string { return 'A-1'; }
				public function getTitle(): string { return 'Archive costs'; }
				public function getBudgetMinor(): int { return 100000; }
			}]; }
		};
	}

	public function resolve(string $class): object {
		$this->resolvedClasses[] = $class;
		return match ($class) {
			'OCA\\NachweisCheck\\Service\\ReadinessService' => new class {
				public function checklist(object $project): array {
					return ['ready' => false, 'checks' => [['id' => 'no_active_plan', 'severity' => 'blocker',
						'count' => 1, 'items' => ['private receipt vendor']]]];
				}
			},
			'OCA\\NachweisCheck\\Service\\PermissionService' => $this->permissions,
			'OCA\\NachweisCheck\\Service\\ProjectService' => $this->project,
			'OCA\\NachweisCheck\\Db\\WorkPackageMapper' => $this->workPackages,
			'OCA\\NachweisCheck\\Service\\DeadlineService' => $this->deadlines,
			'OCA\\NachweisCheck\\Service\\FinplanService' => $this->finplans,
			'OCA\\NachweisCheck\\Db\\ReceiptMapper' => new class($this) {
				public function __construct(private NachweisCheckTestServices $owner) {}
				public function findDuplicate(int $project, string $vendor, string $date, int $total, ?string $invoiceNo): ?object {
					return $this->owner->possibleDuplicate ? new \stdClass() : null;
				}
			},
			'OCA\\NachweisCheck\\Service\\ReceiptService' => new class($this) {
				public function __construct(private NachweisCheckTestServices $owner) {}
				public function create(int $project, string $vendor, ?string $invoiceNo, string $invoiceDate, ?string $paymentDate, string $currency, ?int $fx, int $total, int $tax, string $purpose, ?int $fileId, string $kind, array $splits, ?string $external, string $actor, bool $confirmDuplicate, ?string $salary): object {
					$this->owner->receiptCreates[] = compact('project', 'vendor', 'invoiceNo', 'invoiceDate', 'currency', 'total', 'tax', 'splits', 'actor', 'confirmDuplicate', 'salary');
					return new class($project, $vendor, $invoiceDate, $currency, $total, $tax, $this->owner->possibleDuplicate, $actor) {
						public function __construct(private int $project, private string $vendor, private string $invoiceDate, private string $currency, private int $total, private int $tax, private bool $duplicate, private string $actor) {}
						public function getId(): int { return 44; }
						public function getProjectId(): int { return $this->project; }
						public function getVendor(): string { return $this->vendor; }
					public function getInvoiceDate(): \DateTimeImmutable { return new \DateTimeImmutable($this->invoiceDate); }
						public function getCurrency(): string { return $this->currency; }
						public function getTotalMinor(): int { return $this->total; }
						public function getTaxMinor(): int { return $this->tax; }
						public function getKind(): string { return 'receipt'; }
						public function getDupFlag(): bool { return $this->duplicate; }
						public function getCreatedBy(): string { return $this->actor; }
					};
				}
				public function getOrFail(int $project, int $receiptId): object { return new class($project) {
					public function __construct(private int $project) {}
					public function getProjectId(): int { return $this->project; }
					public function getCreatedBy(): string { return 'alice'; }
				}; }
			},
			'OCA\\NachweisCheck\\Service\\WorkPackageService' => new class($this->workPackages) {
				public function __construct(private object $packages) {}
				public function getOrFail(int $project, int $package): object { return $this->packages->findByProject($project)[0]; }
				public function requireBookable(object $package): void {}
			},
			'OCA\\NachweisCheck\\Db\\ProjectMemberMapper' => new class {
				public function findByProjectAndUid(int $projectId, string $uid): object { return new \stdClass(); }
			},
			'OCA\\NachweisCheck\\Service\\TimeEntryService' => new class($this) {
				public function __construct(private NachweisCheckTestServices $owner) {}
				public function create(int $project, int $package, string $uid, string $date, int $minutes, string $note, ?string $external, string $actor): object {
					return $this->owner->timeEntries[31] = new class($uid, $minutes) {
						public function __construct(private string $uid, private int $minutes) {}
						public function getId(): int { return 31; }
						public function getUid(): string { return $this->uid; }
						public function getApId(): int { return 5; }
						public function getMinutes(): int { return $this->minutes; }
						public function getEntryDate(): \DateTimeImmutable { return new \DateTimeImmutable('2026-03-04'); }
					};
				}
				public function getOrFail(int $project, int $id): object { return $this->owner->timeEntries[$id]; }
			},
			default => throw new \LogicException('Unexpected NachweisCheck service: ' . $class),
		};
	}
}
