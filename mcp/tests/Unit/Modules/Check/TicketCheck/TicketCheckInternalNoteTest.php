<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\TicketCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;
use OCA\Mcp\Modules\Check\TicketCheck\Reading\TicketCheckReader;
use OCA\Mcp\Modules\Check\TicketCheck\TicketCheckModule;
use OCA\Mcp\Modules\Check\TicketCheck\TicketCheckToolCatalog;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\AddInternalNote;
use OCA\Mcp\Modules\Check\TicketCheck\Writing\TicketCheckInternalNotes;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class TicketCheckInternalNoteTest extends TestCase {
    use AssertsReadablePlans;

    public function testConfirmedNoteUsesNativeInternalOnlyPathAndIsIdempotent(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_add_internal_note';
        $arguments = ['ticketId' => 3, 'content' => '  Internal follow-up.  '];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);

        self::assertSame([
            'requestedTicketId' => 3,
            'ticketId' => 7,
            'number' => 'TC-00007',
            'title' => 'Access request',
        ], $plan['target']);
        self::assertSame(['visibility' => 'internal', 'content' => 'Internal follow-up.'], $plan['note']);
        self::assertStringContainsString('internal only', $module->renderPlan($tool, $plan));
        self::assertStringContainsString('Internal follow-up.', $module->renderPlan($tool, $plan));
        self::assertSame([], $native->writes);

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['ticketId' => 7, 'commentId' => 501, 'visibility' => 'internal'], $result['note']);
        self::assertSame([[7, 'Internal follow-up.', true, false]], $native->writes);
        self::assertSame([true], $native->inTransaction);
        self::assertSame(0, $native->publicNotifications);
        self::assertSame(['ticket_id' => 7, 'comment_id' => 501], $result['operation']['resource_refs']);

        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->writes);
    }

    public function testChangedSurvivingTicketRequiresAChangedPlan(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_add_internal_note';
        $arguments = ['ticketId' => 3, 'content' => 'Internal follow-up.'];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $native->activeTicketId = 8;

        $this->expectException(PlanChanged::class);
        $module->call($tool, $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ], 'alice');
    }

    public function testReplayRequiresTheInternalNoteStillBelongsToTheSurvivingTicket(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_add_internal_note';
        $arguments = ['ticketId' => 3, 'content' => 'Internal follow-up.'];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $module->call($tool, $confirmed, 'alice');
        $native->commentTicketId = 99;

        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $module->call($tool, $confirmed, 'alice');
    }

    public function testNativeStaffAndTicketAccessAreRequired(): void {
        [$module, $native] = $this->fixture();
        $native->canCreateInternal = false;
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->preview('ticketcheck_add_internal_note', ['ticketId' => 3, 'content' => 'Internal follow-up.'], 'alice');
    }

    public function testNativePerTicketVisibilityAndCommentPermissionAreRequired(): void {
        foreach (['canViewTicket', 'canComment'] as $permission) {
            [$module, $native] = $this->fixture();
            $native->{$permission} = false;
            try {
                $module->preview('ticketcheck_add_internal_note', ['ticketId' => 3, 'content' => 'Internal follow-up.'], 'alice');
                self::fail('Ticket resource ACL must be rechecked before a note is planned.');
            } catch (ToolFailure $failure) {
                self::assertSame(ToolFailure::NOT_FOUND, $failure->getMessage());
            }
            self::assertSame([], $native->writes);
        }
    }

    /** @return array{TicketCheckModule, TicketNoteNativeFixture} */
    private function fixture(): array {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $native = new TicketNoteNativeFixture($db);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn(TicketCheckNativeServices::VERSION);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $services = new TicketCheckNativeServices($native->resolve(...));
        $access = new TicketCheckAccess($apps, $users, $session, $services);
        $reader = new TicketCheckReader($access, $services);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $notes = new TicketCheckInternalNotes($access, $services);
        $factories = [];
        foreach (TicketCheckToolCatalog::classes() as $toolClass) {
            $factories[$toolClass::definition()->name] = match ($toolClass::definition()->name) {
                'ticketcheck_list_tickets' => static fn (): Tool => new $toolClass($reader),
                'ticketcheck_add_internal_note' => static fn (): Tool => new $toolClass($writes, $notes),
                default => throw new \LogicException('Unexpected TicketCheck tool: ' . $toolClass),
            };
        }

        return [new TicketCheckModule($factories, $access), $native];
    }
}

final class TicketNoteNativeFixture {
    public array $writes = [];
    public array $inTransaction = [];
    public int $publicNotifications = 0;
    public int $activeTicketId = 7;
    public int $commentTicketId = 7;
    public bool $canCreateInternal = true;
    public bool $canViewTicket = true;
    public bool $canComment = true;
    private object $permissions;
    private object $tickets;
    private object $comments;
    private object $service;

    public function __construct(public \OCP\IDBConnection $db) {
        $this->permissions = new class($this) {
            public function __construct(private TicketNoteNativeFixture $owner) {}
            public function isGuest(): bool { return false; }
            public function canViewHelpdeskOverview(string $uid): bool { return $uid === 'alice'; }
            public function canCreateInternalNotes(): bool { return $this->owner->canCreateInternal; }
            public function canViewTicketWithProjectAccess(object $ticket): bool { return $this->owner->canViewTicket; }
            public function canCommentOnTicket(object $ticket): bool { return $this->owner->canComment; }
        };
        $this->tickets = new class {
            public function find(int $ticketId): object { return new TicketNoteFakeTicket($ticketId); }
        };
        $this->comments = new class($this) {
            public function __construct(private TicketNoteNativeFixture $owner) {}
            public function find(int $commentId): object {
                return new TicketNoteFakeComment($commentId, $this->owner->commentTicketId, true);
            }
        };
        $this->service = new class($this) {
            public function __construct(private TicketNoteNativeFixture $owner) {}
            public function getActiveTicket(int $ticketId): object {
                return new TicketNoteFakeTicket($this->owner->activeTicketId);
            }
            public function addComment(int $ticketId, string $content, bool $isInternal, bool $requireOpen, callable $assertAuthorized): object {
                $ticket = new TicketNoteFakeTicket($ticketId);
                $assertAuthorized($ticket);
                $this->owner->writes[] = [$ticketId, $content, $isInternal, $requireOpen];
                $this->owner->inTransaction[] = $this->owner->db->inTransaction();
                if (!$isInternal) {
                    $this->owner->publicNotifications++;
                }
                return new TicketNoteFakeComment(501, $ticketId, $isInternal);
            }
        };
    }

    public function resolve(string $class): object {
        return match ($class) {
            'OCA\\Ticketcheck\\Service\\PermissionService' => $this->permissions,
            'OCA\\Ticketcheck\\Db\\TicketMapper' => $this->tickets,
            'OCA\\Ticketcheck\\Db\\CommentMapper' => $this->comments,
            'OCA\\Ticketcheck\\Service\\TicketService' => $this->service,
            default => throw new \LogicException('Unexpected TicketCheck service: ' . $class),
        };
    }
}

final class TicketNoteFakeTicket {
    public function __construct(private int $id) {}
    public function getId(): int { return $this->id; }
    public function getTicketNumber(): string { return 'TC-' . str_pad((string)$this->id, 5, '0', STR_PAD_LEFT); }
    public function getTitle(): string { return 'Access request'; }
}

final class TicketNoteFakeComment {
    public function __construct(private int $id, private int $ticketId, private bool $internal) {}
    public function getId(): int { return $this->id; }
    public function getTicketId(): int { return $this->ticketId; }
    public function getIsInternal(): bool { return $this->internal; }
    public function getDeletedAt(): ?\DateTime { return null; }
}
