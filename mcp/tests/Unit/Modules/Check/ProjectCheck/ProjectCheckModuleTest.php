<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ProjectCheck;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\ProjectCheckModule;
use OCA\Mcp\Modules\Check\ProjectCheck\ProjectCheckToolCatalog;
use OCA\Mcp\Modules\Check\ProjectCheck\Reading\ProjectCheckReader;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckTimeEntries;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckProjects;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateOwnTimeEntry;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\UpdateOwnTimeEntry;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class ProjectCheckModuleTest extends TestCase {
    use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

    public function testTheModuleRendersItsWritePlanAsReadableSafeText(): void {
        [$module] = $this->fixture();
        $tool = 'projectcheck_create_own_time_entry';
        $plan = $module->preview($tool, ['projectId' => 17, 'date' => '2026-12-01', 'hours' => 2.5, 'description' => 'Review'], 'alice');
        $teamMember = ['target' => ['projectId' => 17, 'projectName' => 'Build', 'memberUserId' => 'alice']];
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            'projectcheck_create_internal_project' => ['after' => ['name' => 'Internal operations', 'project_type' => 'internal']],
            'projectcheck_update_commercial_price' => ['target' => ['id' => 17, 'name' => 'Build'], 'before' => ['status' => 'unknown'],
                'after' => ['status' => 'agreed', 'type' => 'fixed', 'amount' => '920.00', 'currency' => 'EUR']],
            'projectcheck_change_project_team_member' => $teamMember + ['after' => ['action' => 'change_role', 'role' => 'Manager']],
            'projectcheck_append_member_hourly_rate' => $teamMember + ['after' => ['effectiveFrom' => '2026-07-01', 'hourlyRate' => '30.25']],
            $tool => $plan,
            'projectcheck_update_own_time_entry' => ['target' => ['timeEntryId' => 71], 'after' => ['date' => '2026-12-02', 'hours' => 3.25]],
            'projectcheck_create_project' => ['target' => ['customerId' => 7, 'customerName' => 'Acme'], 'after' => ['name' => 'Build', 'status' => 'Active']],
            'projectcheck_change_project_status' => ['target' => ['id' => 17, 'name' => 'Build'], 'before' => ['status' => 'Active'], 'after' => ['status' => 'Completed']],
            'projectcheck_create_customer' => ['after' => ['name' => 'Acme']],
            'projectcheck_onboard_customer_project' => [
                'target' => ['customer' => ['mode' => 'new', 'name' => 'New customer']],
                'projectAfter' => ['name' => 'Build'],
            ],
            'projectcheck_update_project' => $module->preview('projectcheck_update_project', [
                'projectId' => 17, 'name' => 'Updated delivery', 'customerId' => 7, 'priority' => 'High',
            ], 'alice'),
            'projectcheck_update_project_budget' => ['target' => ['id' => 17, 'name' => 'Build'], 'before' => ['total_budget' => 0], 'after' => ['total_budget' => 1000]],
        ]);
    }
    public function testTheModulePublishesAppQualifiedToolsAndDeniesReadsByDefault(): void {
        [$module] = $this->fixture();
        $definitions = $module->definitions();

        self::assertCount(20, $definitions);
        self::assertSame(array_fill(0, count($definitions), 'projectcheck'), array_column($definitions, 'module'));
        self::assertSame(array_fill(0, count($definitions), 'projectcheck'), array_column($definitions, 'app'));
        self::assertContains('query', ProjectCheckToolCatalog::definition('projectcheck_search_projects')['inputSchema']['required']);
        $pending = ProjectCheckToolCatalog::definition('projectcheck_read_project_pending_work');
        self::assertSame('read', $pending['operation']);
        self::assertArrayNotHasKey('confirm', $pending['inputSchema']['properties']);
        self::assertFalse(GrantPolicy::defaultGranted('projectcheck', 'read'));
        self::assertFalse(GrantPolicy::defaultGranted('projectcheck', 'create'));
        self::assertArrayNotHasKey('hourly_rate', ProjectCheckToolCatalog::definition('projectcheck_create_own_time_entry')['inputSchema']['properties']);
    }

    public function testCreateProjectPlanIncludesBudgetValuesThatWillBeApplied(): void {
        [$module] = $this->fixture();
        $plan = $module->preview('projectcheck_create_project', [
            'customerId' => 7, 'name' => 'Launch', 'totalBudget' => 2500, 'hourlyRate' => 125, 'costRateMode' => 'project',
        ], 'alice');

        $rendered = $module->renderPlan('projectcheck_create_project', $plan);

        self::assertStringContainsString('2500', (string)$rendered);
        self::assertStringContainsString('125', (string)$rendered);
        self::assertStringContainsString('project', (string)$rendered);
    }

    public function testBudgetPlanRendersHourlyOnlyAndRateModeOnlyChanges(): void {
        [$module] = $this->fixture();
        foreach ([['hourlyRate' => 125], ['costRateMode' => 'employee']] as $change) {
            $plan = $module->preview('projectcheck_update_project_budget', ['projectId' => 17] + $change, 'alice');
            $rendered = $module->renderPlan('projectcheck_update_project_budget', $plan);
            self::assertNotNull($rendered);
            self::assertStringContainsString((string)reset($change), $rendered);
        }
    }

    public function testCustomerSearchAndTeamHoursUseNativeVisibilityAndBoundedProjectFilters(): void {
        [$module, $native] = $this->fixture();
        $customers = $module->call('projectcheck_search_customers', ['query' => 'Acme', 'limit' => 1], 'alice')['structuredContent'];
        $entries = $module->call('projectcheck_list_project_time_entries', [
            'projectId' => 17, 'from' => '2026-01-01', 'to' => '2026-12-31', 'limit' => 10, 'offset' => 20,
        ], 'alice')['structuredContent'];

        self::assertSame([['id' => 7, 'name' => 'Acme']], $customers['items']);
        self::assertSame(2, $native->customers->filters['limit']);
        self::assertSame('Acme', $native->customers->filters['search']);
        self::assertSame(0, $native->customers->filters['offset']);
        self::assertTrue($customers['hasMore']);
        self::assertSame(1, $customers['nextOffset']);
        self::assertSame(17, $native->timeEntryMapper->filters['project_id']);
        self::assertSame('2026-01-01', $native->timeEntryMapper->filters['date_from']);
        self::assertSame(11, $native->timeEntryMapper->filters['limit']);
        self::assertSame(20, $native->timeEntryMapper->filters['offset']);
        self::assertSame('alice', $entries['items'][0]['userId']);
        self::assertArrayNotHasKey('hourly_rate', $entries['items'][0]);
    }

    public function testCustomerCreationIsConfirmedAndReplayDoesNotDuplicate(): void {
        [$module, $native] = $this->fixture();
        $tool = 'projectcheck_create_customer';
        $arguments = ['name' => 'New customer', 'email' => 'a@example.test'];
        $plan = $module->preview($tool, $arguments, 'alice');
        self::assertSame(0, $native->customers->creates);

        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        $replay = $module->call($tool, $confirmed, 'alice')['structuredContent'];

        self::assertSame(1, $native->customers->creates);
        self::assertSame(7, $result['customer']['id']);
        self::assertTrue($replay['operation']['replayed']);
    }

    public function testTeamHoursRequireNativeProjectVisibilityAndOneYearMaximum(): void {
        [$module, $native] = $this->fixture();
        $native->projects->canViewTeam = false;
        try {
            $module->call('projectcheck_list_project_time_entries', ['projectId' => 17, 'from' => '2026-01-01', 'to' => '2026-01-31'], 'alice');
            self::fail('Users without team visibility must not read other users’ hours.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        $native->projects->canViewTeam = true;
        $this->expectException(\InvalidArgumentException::class);
        $module->call('projectcheck_list_project_time_entries', ['projectId' => 17, 'from' => '2024-01-01', 'to' => '2026-01-01'], 'alice');
    }

    public function testForeignProjectCannotReadBudget(): void {
        [$module, $native] = $this->fixture(projectAccessible: false);

        try {
            $module->call('projectcheck_read_project', ['projectId' => 17], 'alice');
            self::fail('A foreign project must be treated as missing.');
        } catch (ToolFailure $exception) {
            self::assertSame(ToolFailure::NOT_FOUND, $exception->getMessage());
        }

        self::assertSame(0, $native->budget->calls);
    }

    public function testReadProjectReturnsOnlyTheNativeBudgetProjection(): void {
        [$module] = $this->fixture();

        $result = $module->call('projectcheck_read_project', ['projectId' => 17], 'alice')['structuredContent'];

        self::assertSame('Delivery refresh', $result['project']['name']);
        self::assertSame(['id' => 7, 'name' => 'Acme'], $result['project']['customer']);
        self::assertSame('Browser-visible summary', $result['project']['description']);
        self::assertSame('Browser-visible details', $result['project']['detailedDescription']);
        self::assertSame('project', $result['project']['costRateMode']);
        self::assertSame('2026-12-01T10:00:00+00:00', $result['project']['revision']);
        self::assertSame('https://nextcloud.example/cloud/index.php/apps/projectcheck/projects/17', $result['project']['url']);
        self::assertSame([
            'total_budget' => 1000.0,
            'used_budget' => 250.0,
            'remaining_budget' => 750.0,
            'consumption_percentage' => 25.0,
            'warning_level' => 'none',
            'used_hours' => 2.5,
            'remaining_hours' => 7.5,
            'hours_estimated' => true,
            'capacity_basis' => 'project_rate',
        ], $result['budget']);
    }

    public function testReadProjectExplainsTerminalStatesAndRoleRestrictions(): void {
        [$module, $native] = $this->fixture();

        $read = static fn (): array => $module->call('projectcheck_read_project', ['projectId' => 17], 'alice')['structuredContent']['statusTransition'];
        self::assertSame(['targets' => ['Paused', 'Completed'], 'restriction' => null], $read());

        $native->projects->canChangeStatus = false;
        self::assertSame(['targets' => [], 'restriction' => 'native_permission_required'], $read());

        $native->projects->status = 'Completed';
        self::assertSame(['targets' => [], 'restriction' => 'no_native_transition'], $read());
    }

    public function testCreateOwnTimeEntryIsConfirmedOnceAndReplayReturnsItsIdentity(): void {
        [$module, $native] = $this->fixture();
        $tool = 'projectcheck_create_own_time_entry';
        $arguments = ['projectId' => 17, 'date' => '2026-12-01', 'hours' => 2.5, 'description' => 'Review'];
        $plan = $module->preview($tool, $arguments, 'alice');

        self::assertSame(0, $native->timeEntries->creates);
        self::assertSame('Review', $plan['after']['description']);
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];

        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        $replay = $module->call($tool, $confirmed, 'alice')['structuredContent'];

        self::assertSame(1, $native->timeEntries->creates);
        self::assertSame('alice', $native->timeEntries->actor);
        self::assertArrayNotHasKey('hourly_rate', $native->timeEntries->payload);
        self::assertSame(71, $result['timeEntry']['id']);
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(71, $replay['operation']['resource_refs']['time_entry_id']);
    }

    public function testOwnTimeEntryCorrectionIsConfirmedAndUsesOnlyEditableFields(): void {
        [$module, $native] = $this->fixture();
        $tool = 'projectcheck_update_own_time_entry';
        $arguments = ['timeEntryId' => 71, 'date' => '2026-12-02', 'hours' => 3.25, 'description' => 'Corrected'];
        $plan = $module->preview($tool, $arguments, 'alice');

        self::assertSame(['date' => '2026-12-02', 'hours' => 3.25, 'description' => 'Corrected'], $plan['after']);
        self::assertSame(0, $native->timeEntries->updates);
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        $replay = $module->call($tool, $confirmed, 'alice')['structuredContent'];

        self::assertSame(1, $native->timeEntries->updates);
        self::assertSame('alice', $native->timeEntries->updateActor);
        self::assertSame(['date' => '2026-12-02', 'hours' => 3.25, 'description' => 'Corrected'], $native->timeEntries->updatePayload);
        self::assertSame(71, $result['timeEntry']['id']);
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(71, $replay['operation']['resource_refs']['time_entry_id']);
    }

    public function testChangedProjectEligibilityIsDeniedBeforeAnyWrite(): void {
        [$module, $native] = $this->fixture();
        $tool = 'projectcheck_create_own_time_entry';
        $arguments = ['projectId' => 17, 'date' => '2026-12-01', 'hours' => 2.5];
        $plan = $module->preview($tool, $arguments, 'alice');
        $native->projects->canAddTime = false;

        try {
            $module->call($tool, $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']], 'alice');
            self::fail('A project that no longer accepts entries must not write.');
        } catch (ToolFailure) {
            self::assertSame(0, $native->timeEntries->creates);
        }
    }

    public function testPreviewRejectsHoursThatWouldRoundOnStorage(): void {
        [$module] = $this->fixture();

        $this->expectException(\InvalidArgumentException::class);
        $module->preview('projectcheck_create_own_time_entry', [
            'projectId' => 17,
            'date' => '2026-12-01',
            'hours' => 1.005,
        ], 'alice');
    }

    public function testInactiveProjectIsRejectedDuringPreview(): void {
        [$module, $native] = $this->fixture();
        $native->projects->projectAllowsTracking = false;

        $this->expectException(ToolFailure::class);
        $module->preview('projectcheck_create_own_time_entry', [
            'projectId' => 17,
            'date' => '2026-12-01',
            'hours' => 2.5,
        ], 'alice');
    }

    /** @return array{ProjectCheckModule, ProjectCheckModuleTestServices} */
    private function fixture(bool $projectAccessible = true): array {
        $app = $this->createStub(IAppManager::class);
        $app->method('getAppVersion')->willReturn(ProjectCheckNativeServices::VERSION);
        $app->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);

        $nativeFake = new ProjectCheckModuleTestServices($projectAccessible);
        $native = new ProjectCheckNativeServices($nativeFake->resolve(...));
        $sessionUser = $this->createStub(IUser::class);
        $sessionUser->method('getUID')->willReturn('alice');
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($sessionUser);
        $access = new ProjectCheckAccess($app, $users, $native, $session);
        $urls = $this->createStub(\OCP\IURLGenerator::class);
        $urls->method('linkToRouteAbsolute')->with('projectcheck.project.show', ['id' => 17])->willReturn('https://nextcloud.example/cloud/index.php/apps/projectcheck/projects/17');
        $reader = new ProjectCheckReader($access, $native, $urls);

        $database = new SqliteDatabase($this, [new Version002700Date20261107000000()]);
        $db = $database->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $localWrite = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);

        $factories = [];
        foreach (ProjectCheckToolCatalog::classes() as $toolClass) {
            if ($toolClass === CreateOwnTimeEntry::class) {
                $factories[$toolClass::definition()->name] = static fn () => new $toolClass($localWrite, new ProjectCheckTimeEntries($access, $native, static function (): void {}));
            } elseif ($toolClass === UpdateOwnTimeEntry::class) {
                $factories[$toolClass::definition()->name] = static fn () => new $toolClass($localWrite, new ProjectCheckTimeEntries($access, $native, static function (): void {}));
            } elseif ($toolClass === \OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateCustomer::class) {
                $factories[$toolClass::definition()->name] = static fn () => new $toolClass($localWrite, new \OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckCustomers($access, $native));
            } elseif ($toolClass === \OCA\Mcp\Modules\Check\ProjectCheck\Tools\UpdateProjectBudget::class) {
                $factories[$toolClass::definition()->name] = static fn () => new $toolClass($localWrite, new ProjectCheckProjects($access, $native, $db));
            } elseif (is_a($toolClass, WriteTool::class, true)) {
                $factories[$toolClass::definition()->name] = static fn () => new $toolClass($localWrite, new ProjectCheckProjects($access, $native, $db));
            } else {
                $factories[$toolClass::definition()->name] = static fn () => new $toolClass($reader);
            }
        }

        return [new ProjectCheckModule($factories, $access), $nativeFake];
    }
}

final class ProjectCheckModuleTestServices {
    public object $projects;
    public object $budget;
    public object $timeEntries;
    public object $customers;
    public object $timeEntryMapper;
    private object $access;

    public function __construct(bool $projectAccessible) {
        $this->access = new class {
            public function canUseApp(string $uid): bool { return $uid === 'alice'; }
        };
        $this->projects = new class($projectAccessible) {
            public bool $canAddTime = true;
            public bool $projectAllowsTracking = true;
            public bool $canViewTeam = true;
            public bool $canChangeStatus = true;
            public string $status = 'Active';
            public function __construct(private bool $accessible) {}
            public function canUserCreateCustomer(string $uid): bool { return $uid === 'alice'; }
            public function canUserCreateProject(string $uid): bool { return $uid === 'alice'; }
            public function canUserEditProject(string $uid, int $projectId): bool { return $this->canUserAccessProject($uid, $projectId); }
            public function canUserChangeProjectStatus(string $uid, int $projectId): bool { return $this->canChangeStatus && $this->canUserAccessProject($uid, $projectId); }
            public function getAllowedStatusTargets(string $status): array { return $status === 'Active' ? ['Paused', 'Completed'] : []; }
            public function canUserViewAllTimeEntries(string $uid): bool { return $uid === 'alice' && $this->canViewTeam; }
            public function canUserSettleProject(string $uid, int $projectId): bool { return $this->canViewTeam && $uid === 'alice' && $projectId === 17; }
            public function canUserAccessProject(string $uid, int $projectId): bool { return $this->accessible && $projectId === 17; }
            public function canUserAddTimeEntryForProject(string $uid, int $projectId): bool { return $this->canAddTime && $this->canUserAccessProject($uid, $projectId); }
            public function getProject(int $projectId): ?ProjectCheckModuleProject {
                if ($projectId !== 17) {
                    return null;
                }
                $project = new ProjectCheckModuleProject();
                $project->allowsTracking = $this->projectAllowsTracking;
                $project->status = $this->status;
                return $project;
            }
            public function searchProjects(string $query, ?string $userId = null, ?int $limit = null): array { return [new ProjectCheckModuleProject()]; }
        };
        $this->budget = new class {
            public int $calls = 0;
            public function getProjectBudgetInfo(object $project, ?string $userId = null): array {
                $this->calls++;
                return [
                    'total_budget' => 1000.0, 'used_budget' => 250.0, 'remaining_budget' => 750.0,
                    'consumption_percentage' => 25.0, 'warning_level' => 'none', 'used_hours' => 2.5,
                    'remaining_hours' => 7.5, 'hours_estimated' => true, 'capacity_basis' => 'project_rate',
                    'capacity_rate' => 100.0, 'alerts' => ['private internal alert'],
                ];
            }
        };
        $this->timeEntries = new class {
            public int $creates = 0;
            public int $updates = 0;
            public ?string $actor = null;
            public array $payload = [];
            public array $updatePayload = [];
            public ?string $updateActor = null;
            public function validateTimeEntryDataDetailed(array $data): array { return ['errors' => [], 'errorCodes' => []]; }
            public function createTimeEntry(array $data, string $userId): ProjectCheckModuleTimeEntry {
                $this->creates++;
                $this->actor = $userId;
                $this->payload = $data;
                return new ProjectCheckModuleTimeEntry();
            }
            public function updateTimeEntry(int $id, array $data, string $userId): ProjectCheckModuleTimeEntry {
                $this->updates++;
                $this->updateActor = $userId;
                $this->updatePayload = $data;
                return new ProjectCheckModuleTimeEntry();
            }
            public function getTimeEntry(int $id): ?ProjectCheckModuleTimeEntry { return $id === 71 ? new ProjectCheckModuleTimeEntry() : null; }
            public function getTimeEntriesByUser(string $userId): array { return [new ProjectCheckModuleTimeEntry()]; }
        };
        $this->customers = new class {
            public int $creates = 0;
            public function searchCustomersForUser(string $uid, string $query): array { return [new ProjectCheckModuleTestCustomer()]; }
            public array $filters = [];
            public function getCustomerListFiltersForUser(string $uid, array $filters): array { $this->filters = ['uid' => $uid] + $filters; return $filters; }
            public function getCustomers(array $filters = []): array {
                $this->filters = $filters;
                return array_slice([new ProjectCheckModuleTestCustomer(), new ProjectCheckModuleOtherCustomer()], $filters['offset'] ?? 0, $filters['limit'] ?? 100);
            }
            public function canUserViewCustomer(string $uid, int $id): bool { return $uid === 'alice' && $id === 7; }
            public function getCustomer(int $id): ?ProjectCheckModuleTestCustomer { return $id === 7 ? new ProjectCheckModuleTestCustomer() : null; }
            public function createCustomer(array $data, string $uid): ProjectCheckModuleTestCustomer { $this->creates++; return new ProjectCheckModuleTestCustomer(); }
        };
        $this->timeEntryMapper = new class {
            public array $filters = [];
            public function findAll(array $filters = []): array { $this->filters = $filters; return [new ProjectCheckModuleTimeEntry()]; }
        };
    }

    public function resolve(string $class): object {
        return match ($class) {
            'OCA\\ProjectCheck\\Service\\AccessControlService' => $this->access,
            'OCA\\ProjectCheck\\Service\\ProjectService' => $this->projects,
            'OCA\\ProjectCheck\\Service\\BudgetService' => $this->budget,
            'OCA\\ProjectCheck\\Service\\TimeEntryService' => $this->timeEntries,
            'OCA\\ProjectCheck\\Db\\TimeEntryMapper' => $this->timeEntryMapper,
            'OCA\\ProjectCheck\\Service\\CustomerService' => $this->customers,
            default => throw new \LogicException('Unexpected ProjectCheck service: ' . $class),
        };
    }
}

final class ProjectCheckModuleProject {
    public bool $allowsTracking = true;
    public function getId(): int { return 17; }
    public function getName(): string { return 'Delivery refresh'; }
    public string $status = 'Active';
    public function getStatus(): string { return $this->status; }
    public function getCustomerId(): int { return 7; }
    public function getCustomerName(): string { return 'Acme'; }
    public function getShortDescription(): string { return 'Browser-visible summary'; }
    public function getDetailedDescription(): string { return 'Browser-visible details'; }
    public function getCategory(): string { return 'delivery'; }
    public function getTags(): string { return 'fixture'; }
    public function getTagsArray(): array { return ['fixture']; }
    public function getUpdatedAt(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-01T10:00:00+00:00'); }
    public function getProjectType(): string { return 'client'; }
    public function getPriority(): string { return 'Medium'; }
    public function getStartDate(): \DateTimeImmutable { return new \DateTimeImmutable('2026-01-01'); }
    public function getEndDate(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-31'); }
    public function allowsTimeTracking(): bool { return $this->allowsTracking; }
    public function getTotalBudget(): float { return 0.0; }
    public function getHourlyRate(): float { return 0.0; }
    public function getCostRateMode(): string { return 'project'; }
}

final class ProjectCheckModuleTestCustomer {
    public function getId(): int { return 7; }
    public function getName(): string { return 'Acme'; }
}

final class ProjectCheckModuleOtherCustomer {
    public function getId(): int { return 8; }
    public function getName(): string { return 'Beta'; }
}

final class ProjectCheckModuleTimeEntry {
    public function getId(): int { return 71; }
    public function getProjectId(): int { return 17; }
    public function getUserId(): string { return 'alice'; }
    public function getFormattedDate(): string { return '2026-12-01'; }
    public function getDate(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-01'); }
    public function getHours(): float { return 2.5; }
    public function getDescription(): string { return 'Review'; }
    public function getHourlyRate(): float { return 125.0; }
    public function getBillingStatus(): string { return 'open'; }
    public function getCost(): float { return 312.5; }
}
