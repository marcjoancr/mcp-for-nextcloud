<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\WorkTimeCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckPlanRenderer;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\WorkTimeCheckToolDefinition;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Writing\WorkTimeCheckCorrections;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class WorkTimeCheckCorrectionTest extends TestCase {
    public function testOwnCorrectionUsesNativeFacadeAndReplaysWithoutRepeating(): void {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $native = new WorkTimeCorrectionNativeFixture();
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $services = new WorkTimeCheckNativeServices($native->resolve(...));
        $access = new WorkTimeCheckAccess($apps, $users, $services);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new WorkTimeCheckCorrections($states, $journal, $access, $services, static fn (): bool => true);
        $tool = WorkTimeCheckToolDefinition::requestOwnTimeEntryCorrection();
        $arguments = [
            'entryId' => 12,
            'justification' => 'Correct the recorded end time',
            'endTime' => '2026-12-03T17:00:00+01:00',
            'description' => 'Client work',
        ];

        $plan = $writer->preview($tool, $arguments, 'alice');
        self::assertSame('manager_approval', $plan['after']['approval']);
        self::assertStringContainsString('manager approval', WorkTimeCheckPlanRenderer::ownTimeEntryCorrection($plan));
        self::assertSame([], $native->requests);

        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $writer->execute($tool, $confirmed, 'alice');
        self::assertSame(12, $result['entry']['entryId']);
        self::assertSame('pending_approval', $result['entry']['status']);
        self::assertSame(['entry_id' => 12], $result['operation']['resource_refs']);
        self::assertSame([['endTime' => '2026-12-03T17:00:00+01:00', 'description' => 'Client work']], $native->requests);

        $retry = $writer->execute($tool, $confirmed, 'alice');
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->requests);
    }

    public function testForeignEntryIsHiddenAndUnavailableNativeFacadeBlocksTheWrite(): void {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $native = new WorkTimeCorrectionNativeFixture();
        $services = new WorkTimeCheckNativeServices($native->resolve(...));
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $access = new WorkTimeCheckAccess($apps, $users, $services);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new WorkTimeCheckCorrections($states, $journal, $access, $services, static fn (): bool => true);
        $tool = WorkTimeCheckToolDefinition::requestOwnTimeEntryCorrection();
        $arguments = ['entryId' => 12, 'justification' => 'Correct the recorded end time', 'description' => 'Client work'];

        $native->entry->owner = 'mallory';
        try {
            $writer->preview($tool, $arguments, 'alice');
            self::fail('A foreign entry must be hidden.');
        } catch (\OCA\Mcp\Mcp\Tools\Results\ToolFailure $failure) {
            self::assertSame(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::NOT_FOUND, $failure->getMessage());
        }
        $native->entry->owner = 'alice';
        $native->supportsFacade = false;
        try {
            $writer->preview($tool, $arguments, 'alice');
            self::fail('The MCP correction tool requires its versioned native facade.');
        } catch (\OCA\Mcp\Mcp\Tools\Results\ToolFailure $failure) {
            self::assertSame(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::FORBIDDEN, $failure->getMessage());
        }
    }

    public function testProjectCheckLinkedEntriesCannotBeCorrectedThroughMcp(): void {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $native = new WorkTimeCorrectionNativeFixture();
        $services = new WorkTimeCheckNativeServices($native->resolve(...));
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $access = new WorkTimeCheckAccess($apps, $users, $services);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new WorkTimeCheckCorrections($states, $journal, $access, $services, static fn (): bool => true);
        $tool = WorkTimeCheckToolDefinition::requestOwnTimeEntryCorrection();
        $arguments = ['entryId' => 12, 'justification' => 'Correct the recorded end time', 'description' => 'Client work'];

        foreach ([['project-7', 0], ['', 902]] as [$projectId, $projectTimeEntryId]) {
            $native->projectId = $projectId;
            $native->projectTimeEntryId = $projectTimeEntryId;
            try {
                $writer->preview($tool, $arguments, 'alice');
                self::fail('ProjectCheck-linked entries must not be changed without ProjectCheck authorization.');
            } catch (\OCA\Mcp\Mcp\Tools\Results\ToolFailure $failure) {
                self::assertSame(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::FORBIDDEN, $failure->getMessage());
            }
        }
        self::assertSame([], $native->requests);
    }

    public function testBasicAuthCorrectionRequiresActiveMobilePlanAndAssignedSeat(): void {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $native = new WorkTimeCorrectionNativeFixture();
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $services = new WorkTimeCheckNativeServices($native->resolve(...));
        $access = new WorkTimeCheckAccess($apps, $users, $services);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new WorkTimeCheckCorrections($states, $journal, $access, $services, static fn (): bool => true);
        $tool = WorkTimeCheckToolDefinition::requestOwnTimeEntryCorrection();
        $arguments = ['entryId' => 12, 'justification' => 'Correct the recorded end time', 'description' => 'Client work'];

        $native->authorization = 'Basic abc';
        $native->mobilePlanActive = false;
        try {
            $writer->preview($tool, $arguments, 'alice');
            self::fail('Basic auth without an active mobile plan must be denied.');
        } catch (\OCA\Mcp\Mcp\Tools\Results\ToolFailure $failure) {
            self::assertSame(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        $native->mobilePlanActive = true;
        $native->mobileSeatAssigned = false;
        try {
            $writer->preview($tool, $arguments, 'alice');
            self::fail('Basic auth without an assigned mobile seat must be denied.');
        } catch (\OCA\Mcp\Mcp\Tools\Results\ToolFailure $failure) {
            self::assertSame(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        $native->authorization = 'Bearer oauth-token';
        self::assertArrayHasKey('plan_state', $writer->preview($tool, $arguments, 'alice'));
        self::assertSame([], $native->requests);
    }

    public function testStaleNativeRevisionReturnsFreshPlanWithoutCompletingTheWrite(): void {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $native = new WorkTimeCorrectionNativeFixture();
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn(WorkTimeCheckNativeServices::VERSION);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $services = new WorkTimeCheckNativeServices($native->resolve(...));
        $access = new WorkTimeCheckAccess($apps, $users, $services);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new WorkTimeCheckCorrections($states, $journal, $access, $services, static fn (): bool => true);
        $tool = WorkTimeCheckToolDefinition::requestOwnTimeEntryCorrection();
        $arguments = ['entryId' => 12, 'justification' => 'Correct the recorded end time', 'description' => 'Client work'];
        $plan = $writer->preview($tool, $arguments, 'alice');
        $native->forceStale = true;

        try {
            $writer->execute($tool, $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']], 'alice');
            self::fail('A native stale revision should produce a fresh confirmation plan.');
        } catch (PlanChanged $changed) {
            self::assertArrayHasKey('operation_id', $changed->plan);
            self::assertNotSame($plan['operation_id'], $changed->plan['operation_id']);
        }
        self::assertSame([], $native->requests);
    }
}

final class WorkTimeCorrectionNativeFixture {
    public WorkTimeCorrectionTestEntry $entry;
    public array $requests = [];
    public bool $supportsFacade = true;
    public string $authorization = 'Bearer test';
    public bool $mobilePlanActive = true;
    public bool $mobileSeatAssigned = true;
    public bool $forceStale = false;
    public string $projectId = '';
    public int $projectTimeEntryId = 0;

    public function __construct() {
        $this->entry = new WorkTimeCorrectionTestEntry($this);
    }

    public function resolve(string $class): object {
        return match ($class) {
            'OCP\\IRequest' => new class($this) { public function __construct(private WorkTimeCorrectionNativeFixture $owner) {} public function getHeader(string $name): string { return $this->owner->authorization; } },
            'OCA\\ArbeitszeitCheck\\Service\\LicenseService' => new class($this) { public function __construct(private WorkTimeCorrectionNativeFixture $owner) {} public function isMobilePlanActive(): bool { return $this->owner->mobilePlanActive; } },
            'OCA\\ArbeitszeitCheck\\Service\\MobileSeatService' => new class($this) { public function __construct(private WorkTimeCorrectionNativeFixture $owner) {} public function isUserAllowed(string $uid): bool { return $this->owner->mobileSeatAssigned; } },
            'OCA\\ArbeitszeitCheck\\Service\\PermissionService' => new class {
                public function isUserAllowedByAccessGroups(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ArbeitszeitCheck\\Db\\TimeEntryMapper' => new class($this) {
                public function __construct(private WorkTimeCorrectionNativeFixture $owner) {}
                public function find(int $id): object { return $this->owner->entry; }
            },
            'OCA\\ArbeitszeitCheck\\Service\\TimeEntryCorrectionService' => new class($this) {
                public function __construct(private WorkTimeCorrectionNativeFixture $owner) {}
                public function supportsMcpOwnCorrectionRequest(): bool { return $this->owner->supportsFacade; }
                public function validateProposal(object $entry, array $proposal): ?string { return null; }
                public function requestOwnCorrection(object $entry, string $uid, string $justification, array $proposal, string $revision): object {
                    if ($this->owner->forceStale) {
                        throw new \InvalidArgumentException('MCP_CORRECTION_STALE');
                    }
                    $this->owner->requests[] = $proposal;
                    $this->owner->entry->status = 'pending_approval';
                    return $this->owner->entry;
                }
            },
            'OCA\\ArbeitszeitCheck\\Service\\TeamResolverService' => new class {
                public function hasAssignableManagerForEmployee(string $uid): bool { return true; }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}

final class WorkTimeCorrectionTestEntry {
    public string $owner = 'alice';
    public function __construct(private WorkTimeCorrectionNativeFixture $fixture) {}
    public string $status = 'completed';
    public function getId(): int { return 12; }
    public function getContentRevision(): string { return str_repeat('a', 64); }
    public function getUserId(): string { return $this->owner; }
    public function getStatus(): string { return $this->status; }
    public function canRequestCorrection(int $window): bool { return true; }
    public function getStartTime(): \DateTime { return new \DateTime('2026-12-03T08:00:00+01:00'); }
    public function getEndTime(): ?\DateTime { return new \DateTime('2026-12-03T16:00:00+01:00'); }
    public function getDescription(): string { return 'Office work'; }
    public function getWorkLocation(): string { return 'office'; }
    public function getDurationHours(): float { return 8.0; }
    public function getIsManualEntry(): bool { return false; }
    public function getUpdatedAt(): \DateTime { return new \DateTime('2026-12-03T16:01:00+01:00'); }
    public function getBreaks(): ?string { return null; }
    public function getProjectCheckProjectId(): ?string { return $this->fixture->projectId; }
    public function getProjectCheckTimeEntryId(): ?int { return $this->fixture->projectTimeEntryId; }
    public function getSummary(): array { return ['id' => 12, 'status' => $this->status]; }
}
