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
        self::assertCount(2, $definitions);
        self::assertSame('worktimecheck', $definitions[0]['module']);
        self::assertSame('arbeitszeitcheck', $definitions[0]['app']);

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
        self::assertCount(2, $definitions);
        self::assertSame('worktimecheck_request_own_manual_entry', $definitions[1]['name']);
        self::assertSame('create', $definitions[1]['operation']);
        self::assertSame(['date', 'startTime', 'endTime', 'justification'], $definitions[1]['inputSchema']['required']);
        self::assertStringContainsString('manager approval queue', strtolower($definitions[1]['description']));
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
        ]);
    }

    /** @return array{WorkTimeCheckModule} */
    private function fixture(WorkTimeCheckTestMapper $mapper): array {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);

        $native = new WorkTimeCheckNativeServices(static fn (string $class): object => match ($class) {
            'OCA\\ArbeitszeitCheck\\Service\\PermissionService' => new class {
                public function isUserAllowedByAccessGroups(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ArbeitszeitCheck\\Db\\TimeEntryMapper' => $mapper,
            default => throw new \LogicException('Unexpected WorkTimeCheck service: ' . $class),
        });
        $access = new WorkTimeCheckAccess($apps, $users, $native);
        $reader = new \OCA\Mcp\Modules\Check\WorkTimeCheck\Reading\WorkTimeCheckReader($access, $native);
        $factories = [
            'worktimecheck_list_own_time_entries' => static fn () => new ListOwnTimeEntries($reader),
            'worktimecheck_request_own_manual_entry' => static fn () => throw new \LogicException('The write factory is not needed in this read fixture.'),
        ];
        self::assertSame(['worktimecheck_list_own_time_entries', 'worktimecheck_request_own_manual_entry'], array_keys(WorkTimeCheckToolCatalog::definitions()));

        return [new WorkTimeCheckModule($factories, $access)];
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
