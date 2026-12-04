<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\WorkTimeCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\ListOwnTimeEntries;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\ListOwnAbsences;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\CompareOwnDutyAbsences;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Reading\WorkTimeCheckDutyCrossReader;
use OCA\Mcp\Modules\Check\DutyCheck\Access\DutyCheckAccess;
use OCA\Mcp\Modules\Check\DutyCheck\Integration\DutyCheckNativeServices;
use OCA\Mcp\Modules\Check\DutyCheck\Reading\DutyCheckReader;
use OCP\IUserSession;
use OCA\Mcp\Modules\Check\WorkTimeCheck\WorkTimeCheckModule;
use OCA\Mcp\Modules\Check\WorkTimeCheck\WorkTimeCheckToolCatalog;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class WorkTimeCheckModuleTest extends TestCase {
    use AssertsReadablePlans;

    public function testListsOnlyAuthenticatedUsersBoundedEntriesAndNarrowFields(): void {
        $mapper = new WorkTimeCheckTestMapper();
        [$module] = $this->fixture($mapper);

        $definitions = $module->definitions();
        self::assertCount(6, $definitions);
        self::assertSame('worktimecheck', $definitions[0]['module']);
        self::assertSame('arbeitszeitcheck', $definitions[0]['app']);
        $crossDefinition = CompareOwnDutyAbsences::definition()->toArray();
        self::assertSame('dutycheck', $crossDefinition['app']);
        self::assertSame(['dutycheck' => ['read']], $crossDefinition['grantAllOf']);
        self::assertSame(['from', 'to'], $crossDefinition['inputSchema']['required']);

        $result = $module->call('worktimecheck_list_own_time_entries', ['limit' => 2, 'offset' => 3], 'alice')['structuredContent'];

        self::assertSame(['alice', 3, 3], $mapper->query);
        self::assertSame(5, $result['nextOffset']);
        self::assertCount(2, $result['items']);
        self::assertSame([
            'id' => 12,
            'startTime' => '2026-12-02T08:30:00+00:00',
            'endTime' => '2026-12-02T16:30:00+00:00',
            'durationHours' => 8.0,
            'status' => 'completed',
            'description' => 'Desk work',
            'isManualEntry' => false,
        ], $result['items'][0]);
        self::assertArrayNotHasKey('userId', $result['items'][0]);
        self::assertArrayNotHasKey('justification', $result['items'][0]);
        self::assertArrayNotHasKey('approvedByUserId', $result['items'][0]);
    }

    public function testListsOnlyOwnAbsencesInAValidatedBoundedRange(): void {
        $mapper = new WorkTimeCheckTestMapper();
        [$module, $absenceReader] = $this->fixture($mapper);
        $result = $module->call('worktimecheck_list_own_absences', [
            'from' => '2026-12-01', 'to' => '2026-12-31', 'limit' => 1,
        ], 'alice')['structuredContent'];

        self::assertSame(['alice', ['date_range' => ['start' => '2026-12-01', 'end' => '2026-12-31']]], $absenceReader->query);
        self::assertCount(1, $result['items']);
        self::assertSame(['id' => 91, 'type' => 'vacation', 'startDate' => '2026-12-03', 'endDate' => '2026-12-04',
            'days' => 2.0, 'status' => 'pending'], $result['items'][0]);
        self::assertSame(1, $result['nextOffset']);
        self::assertArrayNotHasKey('reason', $result['items'][0]);
    }

    public function testCrossCheckUsesTheSameSessionUserAndOnlyBlockingApprovedAbsences(): void {
        $mapper = new WorkTimeCheckTestMapper();
        [, $absenceReader, $workAccess, $workNative] = $this->fixture($mapper);
        $absenceReader->items = [
            new WorkTimeCheckTestAbsence(91, 'vacation', 'approved', '2026-12-10', '2026-12-10'),
            new WorkTimeCheckTestAbsence(92, 'home_office', 'approved'),
            new WorkTimeCheckTestAbsence(93, 'sick_leave', 'pending'),
            new WorkTimeCheckTestAbsence(94, 'unknown_type', 'approved'),
        ];
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(DutyCheckNativeServices::VERSION);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $roster = new class {
            public ?string $calledUid = null;
            public function myRoster(string $uid, ?string $from = null, ?string $to = null, bool $includeStandby = true): array {
                $this->calledUid = $uid;
                return [['id' => 10, 'periodStatus' => 'published', 'dutyDate' => '2026-12-10',
                    'startTime' => '09:00', 'endTime' => '17:00', 'breakMinutes' => 30, 'locationName' => 'Office']];
            }
        };
        $native = new DutyCheckNativeServices(static fn (string $class): object => match ($class) {
            'OCA\\DutyCheck\\Service\\AccessControlService' => new class {
                public function canUseApp(string $uid): bool { return $uid === 'alice'; }
                public function requireEmployee(string $uid): void { if ($uid !== 'alice') { throw new \RuntimeException(); } }
            },
            'OCA\\DutyCheck\\Service\\RosterService' => $roster,
            default => throw new \LogicException($class),
        });
        $dutyAccess = new DutyCheckAccess($apps, $users, $session, $native);
        $cross = new WorkTimeCheckDutyCrossReader($workAccess, $workNative, new DutyCheckReader($dutyAccess, $native));
        $result = $cross->compare(['from' => '2026-12-01', 'to' => '2026-12-31'], 'alice');
        self::assertCount(1, $result['conflicts']);
        self::assertSame(['shiftId' => 10, 'absenceId' => 91, 'date' => '2026-12-10',
            'status' => 'approved_absence_overlaps_shift'], $result['conflicts'][0]);
        self::assertSame('alice', $roster->calledUid);
        self::assertSame(['alice', ['date_range' => ['start' => '2026-12-01', 'end' => '2026-12-31']]], $absenceReader->query);
    }

    public function testEmptyUidIsDeniedBeforeMapperCanRunUnscoped(): void {
        $mapper = new WorkTimeCheckTestMapper();
        [$module] = $this->fixture($mapper);

        $this->expectException(ToolFailure::class);
        $module->call('worktimecheck_list_own_time_entries', [], '');
    }

    public function testManualEntryRequestIsPublishedAsConfirmedCreate(): void {
        $mapper = new WorkTimeCheckTestMapper();
        [$module] = $this->fixture($mapper);

        $definitions = $module->definitions();
        self::assertCount(6, $definitions);
        self::assertSame('worktimecheck_request_own_manual_entry', $definitions[3]['name']);
        self::assertSame('create', $definitions[3]['operation']);
        self::assertSame(['date', 'startTime', 'endTime', 'justification'], $definitions[3]['inputSchema']['required']);
        self::assertStringContainsString('manager approval queue', strtolower($definitions[3]['description']));
        self::assertSame('worktimecheck_request_own_absence', $definitions[4]['name']);
        self::assertSame('create', $definitions[4]['operation']);
        self::assertSame('worktimecheck_request_own_time_entry_correction', $definitions[5]['name']);
        self::assertSame('edit', $definitions[5]['operation']);
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            'worktimecheck_request_own_manual_entry' => [
                'after' => [
                    'date' => '2026-12-03',
                    'startTime' => '2026-12-03 08:00:00',
                    'endTime' => '2026-12-03 16:00:00',
                    'timezone' => 'Europe/Berlin',
                    'justification' => 'Correct missing manual record',
                    'description' => 'Office work',
                    'breaks' => [[
                        'start' => '2026-12-03T12:00:00+01:00',
                        'end' => '2026-12-03T12:30:00+01:00',
                        'minutes' => 30,
                        'automatic' => true,
                    ]],
                ],
                'operation_id' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.1796371200.' . str_repeat('b', 64),
            ],
            'worktimecheck_request_own_absence' => [
                'absence' => ['type' => 'vacation', 'start_date' => '2026-12-24', 'end_date' => '2026-12-28', 'reason' => 'Family holiday'],
                'nativeOutcome' => 'auto_approved_if_native_policy_unchanged',
                'operation_id' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.1796371200.' . str_repeat('b', 64),
            ],
            'worktimecheck_request_own_time_entry_correction' => [
                'target' => ['entryId' => 12],
                'before' => ['startTime' => '2026-12-03T08:00:00+01:00', 'status' => 'completed'],
                'after' => ['proposal' => ['endTime' => '2026-12-03T17:00:00+01:00'], 'approval' => 'manager_approval'],
                'operation_id' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa.1796371200.' . str_repeat('b', 64),
            ],
        ]);
    }

    public function testCorrectionDefinitionIsHiddenWithoutNativeCompanion(): void {
        $mapper = new WorkTimeCheckTestMapper();
        [$module] = $this->fixture($mapper, false);

        self::assertNotContains('worktimecheck_request_own_time_entry_correction', array_column($module->definitions(), 'name'));
        $this->expectException(\OCA\Mcp\Mcp\Tools\Validation\UnknownToolException::class);
        $module->call('worktimecheck_request_own_time_entry_correction', [], 'alice');
    }

    /** @return array{WorkTimeCheckModule, WorkTimeCheckTestAbsences, WorkTimeCheckAccess, WorkTimeCheckNativeServices} */
    private function fixture(WorkTimeCheckTestMapper $mapper, bool $canCorrect = true): array {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);

        $absenceReader = new WorkTimeCheckTestAbsences();
        $native = new WorkTimeCheckNativeServices(static fn (string $class): object => match ($class) {
            'OCA\\ArbeitszeitCheck\\Service\\PermissionService' => new class {
                public function isUserAllowedByAccessGroups(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ArbeitszeitCheck\\Db\\TimeEntryMapper' => $mapper,
            'OCA\\ArbeitszeitCheck\\Service\\AbsenceService' => $absenceReader,
            default => throw new \LogicException('Unexpected WorkTimeCheck service: ' . $class),
        });
        $access = new WorkTimeCheckAccess($apps, $users, $native);
        $reader = new \OCA\Mcp\Modules\Check\WorkTimeCheck\Reading\WorkTimeCheckReader($access, $native);
        $factories = [
            'worktimecheck_list_own_time_entries' => static fn () => new ListOwnTimeEntries($reader),
            'worktimecheck_list_own_absences' => static fn () => new ListOwnAbsences($reader),
            'worktimecheck_compare_own_absences_with_duty' => static fn () => throw new \LogicException('The cross read factory is not needed in this fixture.'),
            'worktimecheck_request_own_manual_entry' => static fn () => throw new \LogicException('The write factory is not needed in this read fixture.'),
            'worktimecheck_request_own_absence' => static fn () => throw new \LogicException('The absence write factory is not needed in this read fixture.'),
            'worktimecheck_request_own_time_entry_correction' => static fn () => throw new \LogicException('The correction write factory is not needed in this read fixture.'),
        ];
        self::assertSame(['worktimecheck_list_own_time_entries', 'worktimecheck_list_own_absences',
            'worktimecheck_compare_own_absences_with_duty', 'worktimecheck_request_own_manual_entry',
            'worktimecheck_request_own_absence', 'worktimecheck_request_own_time_entry_correction'], array_keys(WorkTimeCheckToolCatalog::definitions()));

        return [new WorkTimeCheckModule($factories, $access, null, static fn (): bool => $canCorrect), $absenceReader, $access, $native];
    }
}

final class WorkTimeCheckTestMapper {
    /** @var array{string, int, int}|null */
    public ?array $query = null;

    public function findByUser(string $userId, ?int $limit = null, ?int $offset = null): array {
        $this->query = [$userId, $limit ?? 0, $offset ?? 0];
        return [new WorkTimeCheckTestEntry(), new WorkTimeCheckTestEntry(), new WorkTimeCheckTestEntry()];
    }
}

final class WorkTimeCheckTestAbsences {
    public ?array $query = null;
    public array $items = [];
    public function getAbsencesByUser(string $userId, array $filters = []): array {
        $range = $filters['date_range'];
        TestCase::assertInstanceOf(\DateTime::class, $range['start']);
        TestCase::assertInstanceOf(\DateTime::class, $range['end']);
        $this->query = [$userId, ['date_range' => [
            'start' => $range['start']->format('Y-m-d'), 'end' => $range['end']->format('Y-m-d'),
        ]]];
        return $this->items !== [] ? $this->items : [new WorkTimeCheckTestAbsence(), new WorkTimeCheckTestAbsence(), new WorkTimeCheckTestAbsence()];
    }
}

final class WorkTimeCheckTestAbsence {
    public function __construct(
        private int $id = 91,
        private string $type = 'vacation',
        private string $status = 'pending',
        private string $startDate = '2026-12-03',
        private string $endDate = '2026-12-04',
    ) {}
    public function getId(): int { return $this->id; }
    public function getUserId(): string { return 'alice'; }
    public function getType(): string { return $this->type; }
    public function getStartDate(): \DateTime { return new \DateTime($this->startDate); }
    public function getEndDate(): \DateTime { return new \DateTime($this->endDate); }
    public function getDays(): ?float { return 2.0; }
    public function getStatus(): string { return $this->status; }
}

final class WorkTimeCheckTestEntry {
    public function getId(): int { return 12; }
    public function getStartTime(): \DateTime { return new \DateTime('2026-12-02T08:30:00+00:00'); }
    public function getEndTime(): ?\DateTime { return new \DateTime('2026-12-02T16:30:00+00:00'); }
    public function getDurationHours(): ?float { return 8.0; }
    public function getStatus(): string { return 'completed'; }
    public function getDescription(): ?string { return 'Desk work'; }
    public function getIsManualEntry(): bool { return false; }
    public function getUserId(): string { return 'alice'; }
    public function getJustification(): ?string { return 'Sensitive approval reason'; }
    public function getApprovedByUserId(): ?string { return 'manager'; }
}
