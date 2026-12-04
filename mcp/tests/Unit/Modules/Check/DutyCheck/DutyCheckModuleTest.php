<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\DutyCheck;

use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\DutyCheck\Tools\CreateShiftDraft;
use OCA\Mcp\Modules\Check\DutyCheck\Writing\DutyCheckShiftDrafts;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCA\Mcp\Modules\Check\DutyCheck\Access\DutyCheckAccess;
use OCA\Mcp\Modules\Check\DutyCheck\DutyCheckModule;
use OCA\Mcp\Modules\Check\DutyCheck\DutyCheckToolCatalog;
use OCA\Mcp\Modules\Check\DutyCheck\Integration\DutyCheckNativeServices;
use OCA\Mcp\Modules\Check\DutyCheck\Reading\DutyCheckReader;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use OCP\AppFramework\Utility\ITimeFactory;

final class DutyCheckModuleTest extends TestCase {
    use AssertsReadablePlans;

    public function testItPublishesBoundedOwnRosterReadAndConfirmedDraftWrite(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['dutycheck_list_own_shifts', 'dutycheck_list_draft_targets', 'dutycheck_create_shift_draft'], array_keys($definitions));
        self::assertTrue($definitions['dutycheck_list_own_shifts']['annotations']['readOnlyHint']);
        self::assertSame(['from', 'to'], $definitions['dutycheck_list_own_shifts']['inputSchema']['required']);
        self::assertFalse($definitions['dutycheck_list_own_shifts']['inputSchema']['additionalProperties']);
        self::assertSame('create', $definitions['dutycheck_create_shift_draft']['operation']);
        self::assertSame(['periodId', 'employeeId', 'locationId', 'dutyDate', 'startTime', 'endTime'],
            $definitions['dutycheck_create_shift_draft']['inputSchema']['required']);
        self::assertTrue($definitions['dutycheck_list_draft_targets']['annotations']['readOnlyHint']);
    }

    public function testItReadsOnlyPublishedOwnShiftsAndReturnsWhitelistedFields(): void {
        [$module, $native] = $this->fixture();

        $result = $module->call('dutycheck_list_own_shifts', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ], 'alice')['structuredContent'];

        self::assertSame(['alice', '2026-12-01', '2026-12-31', false], $native->calls['myRoster'][0]);
        self::assertSame([
            'id' => 10,
            'periodStatus' => 'published',
            'dutyDate' => '2026-12-04',
            'startTime' => '09:00',
            'endTime' => '17:00',
            'breakMinutes' => 30,
            'locationName' => 'Office',
        ], $result['items'][0]);
        self::assertSame('2026-12-01', $result['from']);
        self::assertSame('2026-12-31', $result['to']);
        self::assertArrayNotHasKey('note', $result['items'][0]);
        self::assertArrayNotHasKey('employeeId', $result['items'][0]);
        self::assertArrayNotHasKey('acknowledgedBy', $result['items'][0]);
    }

    public function testConfirmedShiftDraftUsesOpenRosterAndReplaysReceipt(): void {
        [$module, $native] = $this->fixture();
        $tool = 'dutycheck_create_shift_draft';
        $arguments = [
            'periodId' => 4,
            'employeeId' => 11,
            'locationId' => 3,
            'dutyDate' => '2026-12-10',
            'startTime' => '09:00',
            'endTime' => '17:00',
            'breakMinutes' => 30,
            'note' => 'Opening shift',
        ];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertStringContainsString('no publication is performed', $module->renderPlan($tool, $plan));
        self::assertSame([], $native->calls['createAssignment'] ?? []);

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(71, $result['assignment']['id']);
        self::assertSame('draft', $result['assignment']['status']);
        self::assertSame([
            [
                'periodId' => 4, 'employeeId' => 11, 'locationId' => 3,
                'dutyDate' => '2026-12-10', 'startTime' => '09:00', 'endTime' => '17:00',
                'breakMinutes' => 30, 'note' => 'Opening shift',
            ],
            'alice', false, false, true, false, false,
        ], $native->calls['createAssignment'][0]);

        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->calls['createAssignment']);
        self::assertSame(['assignment_id' => 71], $retry['operation']['resource_refs']);
        $native->plannedLocation = false;
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $module->call($tool, $confirmed, 'alice');
    }

    public function testDraftTargetsExposeOnlyPlannerVisibleOpenAndActiveChoices(): void {
        [$module] = $this->fixture();
        $result = $module->call('dutycheck_list_draft_targets', ['limit' => 10], 'alice')['structuredContent'];
        self::assertSame([['id' => 4, 'startDate' => '2026-12-01', 'endDate' => '2026-12-31']], $result['periods']['items']);
        self::assertSame([['id' => 11, 'name' => 'Alice']], $result['employees']['items']);
        self::assertSame([['id' => 3, 'name' => 'Office', 'timezone' => 'Europe/Berlin']], $result['locations']['items']);
    }

    public function testItRejectsRangesLongerThanNinetyDays(): void {
        [$module, $native] = $this->fixture();

        try {
            $module->call('dutycheck_list_own_shifts', [
                'from' => '2026-01-01',
                'to' => '2026-04-01',
            ], 'alice');
            self::fail('Expected a bounded range validation failure.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('90 days', $exception->getMessage());
        }

        self::assertSame([], $native->calls['myRoster'] ?? []);
    }

    public function testItFiltersRowsOutsideTheCallerRequestedRange(): void {
        [$module] = $this->fixture();

        $result = $module->call('dutycheck_list_own_shifts', [
            'from' => '2026-12-10',
            'to' => '2026-12-20',
        ], 'alice')['structuredContent'];

        self::assertSame([], $result['items']);
    }

    public function testSessionMismatchOrMissingEmployeeAccessStopsTheQuery(): void {
        foreach ([['sessionUid' => 'bob', 'allowed' => true], ['sessionUid' => 'alice', 'allowed' => false]] as $options) {
            [$module, $native] = $this->fixture(...$options);
            try {
                $module->call('dutycheck_list_own_shifts', [
                    'from' => '2026-12-01',
                    'to' => '2026-12-31',
                ], 'alice');
                self::fail('Expected a permission failure.');
            } catch (ToolFailure $failure) {
                self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
            }
            self::assertSame([], $native->calls['myRoster'] ?? []);
        }
    }

    public function testUnsupportedOrAbsentDutyCheckIsHidden(): void {
        [$old] = $this->fixture(version: '0.3.17');
        self::assertFalse($old->permits('alice'));
        [$absent] = $this->fixture(nativeAvailable: false);
        self::assertFalse($absent->permits('alice'));
    }

    /** @return array{DutyCheckModule, DutyCheckFakeServices} */
    private function fixture(
        string $version = '0.3.16',
        bool $nativeAvailable = true,
        bool $allowed = true,
        string $sessionUid = 'alice',
    ): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $sessionUser = $this->createStub(IUser::class);
        $sessionUser->method('getUID')->willReturn($sessionUid);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($sessionUser);
        $native = new DutyCheckFakeServices($allowed);
        $services = new DutyCheckNativeServices(static function (string $class) use ($native, $nativeAvailable): object {
            if (!$nativeAvailable) {
                throw new \RuntimeException('Optional DutyCheck app is absent.');
            }
            return $native->service($class);
        });
        $access = new DutyCheckAccess($apps, $users, $session, $services);
        $reader = new DutyCheckReader($access, $services);
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $drafts = new DutyCheckShiftDrafts($access, $services);
        $factories = [];
        foreach (DutyCheckToolCatalog::classes() as $tool) {
            $factories[$tool::definition()->name] = $tool::definition()->operation === 'read'
                ? static fn (): Tool => new $tool($reader)
                : static fn (): Tool => new CreateShiftDraft($writes, $drafts);
        }

        return [new DutyCheckModule($factories, $access), $native];
    }
}

final class DutyCheckFakeServices {
    public bool $plannedLocation = true;
    /** @var array<string, list<array<int, mixed>>> */
    public array $calls = [];

    public function __construct(public bool $allowed) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\DutyCheck\\Service\\AccessControlService' => new class($this) {
                public function __construct(private DutyCheckFakeServices $owner) {}
                public function canUseApp(string $uid): bool { return $this->owner->allowed && $uid === 'alice'; }
                public function requireEmployee(string $uid): void {
                    if (!$this->owner->allowed || $uid !== 'alice') {
                        throw new \RuntimeException('employee access denied');
                    }
                }
                public function requirePlannerOrAdmin(string $uid): void {
                    if ($uid !== 'alice') { throw new \RuntimeException('planner access denied'); }
                }
            },
            'OCA\\DutyCheck\\Service\\PlannerLocationScopeService' => new class($this) {
                public function __construct(private DutyCheckFakeServices $owner) {}
                public function locationIdsFor(string $uid): array { return [3]; }
                public function assertCanPlanLocationOr(string $uid, int $id, string $code): void {
                    if ($uid !== 'alice' || $id !== 3 || !$this->owner->plannedLocation) { throw new \InvalidArgumentException($code); }
                }
            },
            'OCA\\DutyCheck\\Service\\RosterService' => new class($this) {
                public function __construct(private DutyCheckFakeServices $owner) {}
                public function myRoster(string $uid, ?string $from = null, ?string $to = null, bool $includeStandby = true): array {
                    $this->owner->calls['myRoster'][] = [$uid, $from, $to, $includeStandby];
                    return [[
                        'id' => 10,
                        'periodId' => 2,
                        'periodStatus' => 'published',
                        'dutyDate' => '2026-12-04',
                        'startTime' => '09:00',
                        'endTime' => '17:00',
                        'breakMinutes' => 30,
                        'note' => 'private note',
                        'locationName' => 'Office',
                        'acknowledgedBy' => 'alice',
                        'kind' => 'shift',
                    ]];
                }
                public function assertPeriodCompanyAccess(string $uid, int $periodId, string $notFoundCode): void {
                    if ($uid !== 'alice' || $periodId !== 4) { throw new \RuntimeException('period access denied'); }
                }
                public function listPeriods(?string $actorUserId = null): array {
                    return [['id' => 4, 'startDate' => '2026-12-01', 'endDate' => '2026-12-31', 'status' => 'open']];
                }
                public function listEmployeeCatalog(?string $actorUserId = null): array {
                    return [['id' => 11, 'displayName' => 'Alice', 'active' => true], ['id' => 12, 'displayName' => 'Inactive', 'active' => false]];
                }
                public function listLocationCatalog(?string $actorUserId = null): array {
                    return [['id' => 3, 'name' => 'Office', 'timezone' => 'Europe/Berlin', 'active' => true],
                        ['id' => 4, 'name' => 'Closed', 'timezone' => 'UTC', 'active' => false]];
                }
                public function peekAssignment(int $id, string $uid): array {
                    TestCase::assertSame([71, 'alice'], [$id, $uid]);
                    return ['periodId' => 4, 'locationId' => 3];
                }
                public function createAssignment(array $payload, string $actor, bool $allowPublishedMarketplace = false,
                    bool $hydrateRoster = true, bool $refreshConflicts = true, bool $useTransaction = true,
                    bool $trustedMarketplaceApply = false): array {
                    $this->owner->calls['createAssignment'][] = [$payload, $actor, $allowPublishedMarketplace,
                        $hydrateRoster, $refreshConflicts, $useTransaction, $trustedMarketplaceApply];
                    return ['createdAssignmentId' => 71];
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}
