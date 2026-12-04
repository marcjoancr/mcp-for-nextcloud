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
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ProjectCheckModuleTest extends TestCase {
    use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

    public function testTheModuleRendersItsWritePlanAsReadableSafeText(): void {
        [$module] = $this->fixture();
        $tool = 'projectcheck_create_own_time_entry';
        $plan = $module->preview($tool, ['projectId' => 17, 'date' => '2026-12-01', 'hours' => 2.5, 'description' => 'Review'], 'alice');
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            $tool => $plan,
            'projectcheck_create_project' => ['target' => ['customerId' => 7, 'customerName' => 'Acme'], 'after' => ['name' => 'Build', 'status' => 'Active']],
            'projectcheck_change_project_status' => ['target' => ['id' => 17, 'name' => 'Build'], 'before' => ['status' => 'Active'], 'after' => ['status' => 'Completed']],
        ]);
    }
    public function testTheModulePublishesFourAppQualifiedToolsAndDeniesReadsByDefault(): void {
        [$module] = $this->fixture();
        $definitions = $module->definitions();

        self::assertCount(6, $definitions);
        self::assertSame(array_fill(0, 6, 'projectcheck'), array_column($definitions, 'module'));
        self::assertSame(array_fill(0, 6, 'projectcheck'), array_column($definitions, 'app'));
        self::assertContains('query', ProjectCheckToolCatalog::definition('projectcheck_search_projects')['inputSchema']['required']);
        self::assertFalse(GrantPolicy::defaultGranted('projectcheck', 'read'));
        self::assertFalse(GrantPolicy::defaultGranted('projectcheck', 'create'));
        self::assertArrayNotHasKey('hourly_rate', ProjectCheckToolCatalog::definition('projectcheck_create_own_time_entry')['inputSchema']['properties']);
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

        self::assertSame(['id' => 17, 'name' => 'Delivery refresh', 'status' => 'Active', 'projectType' => 'client', 'priority' => 'Medium', 'startDate' => '2026-01-01', 'endDate' => '2026-12-31'], $result['project']);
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
        $access = new ProjectCheckAccess($app, $users, $native);
        $reader = new ProjectCheckReader($access, $native);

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
                $factories[$toolClass::definition()->name] = static fn () => new $toolClass($localWrite, new ProjectCheckTimeEntries($access, $native));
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
    private object $access;

    public function __construct(bool $projectAccessible) {
        $this->access = new class {
            public function canUseApp(string $uid): bool { return $uid === 'alice'; }
        };
        $this->projects = new class($projectAccessible) {
            public bool $canAddTime = true;
            public bool $projectAllowsTracking = true;
            public function __construct(private bool $accessible) {}
            public function canUserAccessProject(string $uid, int $projectId): bool { return $this->accessible && $projectId === 17; }
            public function canUserAddTimeEntryForProject(string $uid, int $projectId): bool { return $this->canAddTime && $this->canUserAccessProject($uid, $projectId); }
            public function getProject(int $projectId): ?ProjectCheckModuleProject {
                if ($projectId !== 17) {
                    return null;
                }
                $project = new ProjectCheckModuleProject();
                $project->allowsTracking = $this->projectAllowsTracking;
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
            public ?string $actor = null;
            public array $payload = [];
            public function validateTimeEntryDataDetailed(array $data): array { return ['errors' => [], 'errorCodes' => []]; }
            public function createTimeEntry(array $data, string $userId): ProjectCheckModuleTimeEntry {
                $this->creates++;
                $this->actor = $userId;
                $this->payload = $data;
                return new ProjectCheckModuleTimeEntry();
            }
            public function getTimeEntry(int $id): ?ProjectCheckModuleTimeEntry { return $id === 71 ? new ProjectCheckModuleTimeEntry() : null; }
            public function getTimeEntriesByUser(string $userId): array { return [new ProjectCheckModuleTimeEntry()]; }
        };
    }

    public function resolve(string $class): object {
        return match ($class) {
            'OCA\\ProjectCheck\\Service\\AccessControlService' => $this->access,
            'OCA\\ProjectCheck\\Service\\ProjectService' => $this->projects,
            'OCA\\ProjectCheck\\Service\\BudgetService' => $this->budget,
            'OCA\\ProjectCheck\\Service\\TimeEntryService' => $this->timeEntries,
            default => throw new \LogicException('Unexpected ProjectCheck service: ' . $class),
        };
    }
}

final class ProjectCheckModuleProject {
    public bool $allowsTracking = true;
    public function getId(): int { return 17; }
    public function getName(): string { return 'Delivery refresh'; }
    public function getStatus(): string { return 'Active'; }
    public function getProjectType(): string { return 'client'; }
    public function getPriority(): string { return 'Medium'; }
    public function getStartDate(): \DateTimeImmutable { return new \DateTimeImmutable('2026-01-01'); }
    public function getEndDate(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-31'); }
    public function allowsTimeTracking(): bool { return $this->allowsTracking; }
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
