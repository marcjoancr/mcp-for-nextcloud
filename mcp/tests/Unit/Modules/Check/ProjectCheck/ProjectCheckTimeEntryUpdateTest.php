<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ProjectCheck;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckTimeEntries;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class ProjectCheckTimeEntryUpdateTest extends TestCase {
    public function testUpdateSnapshotOnlyPlansDateDurationAndDescription(): void {
        $native = new ProjectCheckUpdateNative();
        $entries = new ProjectCheckTimeEntries($this->access($native), new ProjectCheckNativeServices($native->resolve(...)), static function (): void {});

        $state = $entries->updateSnapshot([
            'timeEntryId' => 71,
            'date' => '2026-12-02',
            'hours' => 3.25,
            'description' => 'Corrected',
        ], 'alice', false);

        self::assertSame(['timeEntryId' => 71, 'projectId' => 17], $state['target']);
        self::assertSame(['date' => '2026-12-01', 'hours' => 2.5, 'description' => 'Original'], $state['before']);
        self::assertSame(['date' => '2026-12-02', 'hours' => 3.25, 'description' => 'Corrected'], $state['after']);

        $entries->applyUpdate($state, 'alice');
        self::assertSame(['date' => '2026-12-02', 'hours' => 3.25, 'description' => 'Corrected'], $native->timeEntries->updatePayload);
        self::assertSame('alice', $native->timeEntries->updateActor);
    }

    public function testForeignAndSettledEntriesCannotBePlanned(): void {
        $native = new ProjectCheckUpdateNative();
        $entries = new ProjectCheckTimeEntries($this->access($native), new ProjectCheckNativeServices($native->resolve(...)), static function (): void {});
        try {
            $entries->updateSnapshot(['timeEntryId' => 72, 'description' => 'x'], 'alice', false);
            self::fail('Foreign entries must look missing.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::NOT_FOUND, $failure->getMessage());
        }
        $native->timeEntries->status = 'paid';
        try {
            $entries->updateSnapshot(['timeEntryId' => 71, 'description' => 'x'], 'alice', false);
            self::fail('Settled entries must not be editable.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }
    }

    private function access(ProjectCheckUpdateNative $native): ProjectCheckAccess {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn(ProjectCheckNativeServices::VERSION);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $session = $this->createStub(IUserSession::class);
        return new ProjectCheckAccess($apps, $users, new ProjectCheckNativeServices($native->resolve(...)), $session);
    }
}

final class ProjectCheckUpdateNative {
    public object $timeEntries;
    private object $access;
    public function __construct() {
        $this->access = new class { public function canUseApp(string $uid): bool { return $uid === 'alice'; } };
        $this->timeEntries = new class {
            public string $status = 'open';
            public array $updatePayload = [];
            public ?string $updateActor = null;
            public function getTimeEntry(int $id): ?object { return $id === 71 ? new ProjectCheckUpdateEntry('alice', $this->status) : ($id === 72 ? new ProjectCheckUpdateEntry('bob', 'open') : null); }
            public function validateTimeEntryDataDetailed(array $data): array { return ['errors' => []]; }
            public function updateTimeEntry(int $id, array $data, string $uid): ProjectCheckUpdateEntry {
                $this->updatePayload = array_intersect_key($data, array_fill_keys(['date', 'hours', 'description'], true));
                $this->updateActor = $uid;
                return new ProjectCheckUpdateEntry($uid, 'open');
            }
        };
    }
    public function resolve(string $class): object {
        return match ($class) {
            'OCA\\ProjectCheck\\Service\\AccessControlService' => $this->access,
            'OCA\\ProjectCheck\\Service\\TimeEntryService' => $this->timeEntries,
            'OCA\\ProjectCheck\\Service\\ProjectService' => new class { public function canUserAccessProject(string $uid, int $id): bool { return $uid === 'alice' && $id === 17; } public function getProject(int $id): object { return new class { public function getId(): int { return 17; } }; } },
            default => throw new \LogicException('Unexpected ProjectCheck service: ' . $class),
        };
    }
}

final class ProjectCheckUpdateEntry {
    public function __construct(private string $userId, private string $status) {}
    public function getId(): int { return 71; }
    public function getProjectId(): int { return 17; }
    public function getUserId(): string { return $this->userId; }
    public function getFormattedDate(): string { return '2026-12-01'; }
    public function getHours(): float { return 2.5; }
    public function getDescription(): string { return 'Original'; }
    public function getBillingStatus(): string { return $this->status; }
}
