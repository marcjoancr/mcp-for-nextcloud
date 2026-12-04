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
use OCA\Mcp\Modules\Check\TicketCheck\Tools\AssignTicket;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\CreateTicket;
use OCA\Mcp\Modules\Check\TicketCheck\Writing\TicketCheckInternalNotes;
use OCA\Mcp\Modules\Check\TicketCheck\Writing\TicketCheckAssignments;
use OCA\Mcp\Modules\Check\TicketCheck\Writing\TicketCheckCreation;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\CreateCustomerSupportTicket;
use OCA\Mcp\Modules\Check\TicketCheck\Writing\TicketCheckCustomerSupportTickets;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;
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

    public function testConfirmedTicketCreationSuppressesCustomerEmailAndReplaysReceipt(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_create_ticket';
        $arguments = ['title' => 'Login issue', 'description' => 'A detailed report for support.', 'priority' => 'high'];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        self::assertSame([], $native->writes);
        self::assertStringContainsString('Customer notification · disabled.', $module->renderPlan($tool, $plan));

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['id' => 8, 'number' => 'TC-00008'], $result['ticket']);
        self::assertSame([[[
            'title' => 'Login issue',
            'description' => 'A detailed report for support.',
            'priority' => 'high',
        ], false]], $native->created);

        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->created);
    }

    public function testCrossModuleSupportTicketUsesLinkedCustomerAndReplaysWithoutNotifying(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_create_customer_support_ticket';
        $arguments = [
            'workspaceId' => 9,
            'companyId' => 42,
            'title' => 'CRM follow-up',
            'description' => 'Customer reported a problem during onboarding.',
            'priority' => 'normal',
        ];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        self::assertSame(31, $plan['target']['ticketCustomerId']);
        self::assertStringContainsString('Acme Ltd', $module->renderPlan($tool, $plan));

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(31, $native->created[0][0]['customer_id']);
        self::assertFalse($native->created[0][1]);
        self::assertSame(8, $result['ticket']['id']);

        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->created);
    }

    public function testTicketActivityExcludesInternalCommentsAndChecksTicketAccess(): void {
        [$module, $native] = $this->fixture();
        $result = $module->call('ticketcheck_list_ticket_activity', ['ticketId' => 3], 'alice')['structuredContent'];
        self::assertSame([7, false, false], $native->activityQuery);
        self::assertSame(1, count($result['items']));
        self::assertSame(['id' => 502, 'author' => 'Agent', 'content' => 'Visible reply', 'contentTruncated' => false,
            'createdAt' => '2026-12-03T10:00:00+00:00'], $result['items'][0]);
        self::assertSame(1, $result['total']);
    }

    public function testTicketActivityTruncatesLongCommentContent(): void {
        [$module, $native] = $this->fixture();
        $native->activityContent = str_repeat('a', 5000);
        $result = $module->call('ticketcheck_list_ticket_activity', ['ticketId' => 3], 'alice')['structuredContent'];
        self::assertSame(4096, strlen($result['items'][0]['content']));
        self::assertTrue($result['items'][0]['contentTruncated']);
    }

    public function testAssignmentChangedUnderTheNativeLockRequiresASecondConfirmation(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_assign_ticket';
        $arguments = ['ticketId' => 3, 'assigneeUid' => 'bob'];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $native->assignedUnderLock = 'carol';
        try {
            $module->call($tool, $arguments + [
                'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
            ], 'alice');
            self::fail('Assignment changed after the plan was read.');
        } catch (\OCA\Mcp\Mcp\Confirmation\PlanChanged $change) {
            self::assertSame('carol', $change->plan['target']['currentAssigneeUid']);
            self::assertSame([], $native->assignments);
            self::assertSame(0, $native->assignmentEmails);
        }
    }

    public function testConfirmedNoteUsesNativeInternalOnlyPathAndIsIdempotent(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_add_internal_note';
        $arguments = ['ticketId' => 3, 'content' => '  Internal follow-up.  '];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $createPlan = $module->call('ticketcheck_create_ticket', [
            'title' => 'Test ticket', 'description' => 'A sufficiently detailed ticket description.', 'priority' => 'normal',
        ], 'alice')['structuredContent'];
        $crossPlan = $module->call('ticketcheck_create_customer_support_ticket', [
            'workspaceId' => 9, 'companyId' => 42, 'title' => 'Support',
            'description' => 'A sufficiently detailed ticket description.', 'priority' => 'normal',
        ], 'alice')['structuredContent'];
        $assignmentPlan = $module->call('ticketcheck_assign_ticket', [
            'ticketId' => 3, 'assigneeUid' => 'bob',
        ], 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            $tool => $plan,
            'ticketcheck_create_ticket' => $createPlan,
            'ticketcheck_create_customer_support_ticket' => $crossPlan,
            'ticketcheck_assign_ticket' => $assignmentPlan,
        ]);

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

    public function testTicketAssignmentShowsNativeNotificationsAndReplaysWithoutRepeatingThem(): void {
        [$module, $native] = $this->fixture();
        $tool = 'ticketcheck_assign_ticket';
        $arguments = ['ticketId' => 3, 'assigneeUid' => 'bob'];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        self::assertSame([], $native->assignments);
        self::assertStringContainsString('TicketCheck may send an assignment email', $module->renderPlan($tool, $plan));
        self::assertSame('bob', $plan['assignment']['assigneeUid']);

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['ticketId' => 7, 'number' => 'TC-00007', 'assigneeUid' => 'bob', 'status' => 'IN_PROGRESS'], $result['ticket']);
        self::assertSame([[7, 'bob']], $native->assignments);
        self::assertSame(1, $native->assignmentEmails);
        self::assertSame(['ticket_id' => 7], $result['operation']['resource_refs']);

        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->assignments);
        self::assertSame(1, $native->assignmentEmails);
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
        $apps->method('getAppVersion')->willReturnMap([
            [TicketCheckNativeServices::APP, TicketCheckNativeServices::VERSION],
            [CustomerCheckNativeServices::APP, CustomerCheckNativeServices::VERSION],
        ]);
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
        $customerNative = new CustomerCheckNativeServices($native->resolveCustomer(...));
        $customerAccess = new CustomerCheckAccess($apps, $users, $customerNative);
        $reader = new TicketCheckReader($access, $services);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $notes = new TicketCheckInternalNotes($access, $services);
        $assignments = new TicketCheckAssignments($states, $journal, $access, $services, static fn (): bool => true);
        $factories = [];
        foreach (TicketCheckToolCatalog::classes() as $toolClass) {
            $factories[$toolClass::definition()->name] = match ($toolClass::definition()->name) {
                'ticketcheck_list_tickets' => static fn (): Tool => new $toolClass($reader),
                'ticketcheck_add_internal_note' => static fn (): Tool => new $toolClass($writes, $notes),
                'ticketcheck_assign_ticket' => static fn (): Tool => new $toolClass($assignments),
                'ticketcheck_list_ticket_activity' => static fn (): Tool => new $toolClass($reader),
                'ticketcheck_create_ticket' => static fn (): Tool => new $toolClass($writes, new TicketCheckCreation($access, $services)),
                'ticketcheck_create_customer_support_ticket' => static fn (): Tool => new $toolClass($writes,
                    new TicketCheckCustomerSupportTickets($access, $services, $customerAccess, $customerNative)),
                default => throw new \LogicException('Unexpected TicketCheck tool: ' . $toolClass),
            };
        }

        return [new TicketCheckModule($factories, $access), $native];
    }
}

final class TicketNoteNativeFixture {
    public array $writes = [];
    public array $created = [];
    public ?array $activityQuery = null;
    public string $activityContent = 'Visible reply';
    public array $inTransaction = [];
    public int $publicNotifications = 0;
    public array $assignments = [];
    public int $assignmentEmails = 0;
    public ?string $assignedUnderLock = null;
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
            public function isAgent(): bool { return true; }
            public function isHelpdeskAdmin(): bool { return false; }
            public function canCreateInternalNotes(): bool { return $this->owner->canCreateInternal; }
            public function canViewTicketWithProjectAccess(object $ticket): bool { return $this->owner->canViewTicket; }
            public function canCommentOnTicket(object $ticket): bool { return $this->owner->canComment; }
            public function canEditTicket(object $ticket): bool { return true; }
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
            public function createTicket(array $data, bool $notifyCustomer = true): object {
                $this->owner->created[] = [$data, $notifyCustomer];
                $this->owner->activeTicketId = 8;
                return new TicketNoteFakeTicket(8);
            }
            public function getComments(int $ticketId, bool $includeInternal = true, bool $includeDeleted = false): array {
                $this->owner->activityQuery = [$ticketId, $includeInternal, $includeDeleted];
                $comments = [
                    new TicketNoteFakeComment(501, $ticketId, true),
                    new TicketNoteFakeComment(502, $ticketId, false, $this->owner->activityContent),
                ];
                return array_values(array_filter($comments, static fn (TicketNoteFakeComment $comment): bool => $includeInternal || !$comment->getIsInternal()));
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
            public function assignTicket(int $ticketId, ?string $userId, ?callable $assertAuthorized = null): object {
                $ticket = new TicketNoteFakeTicket($ticketId, $this->owner->assignedUnderLock);
                $assertAuthorized?->__invoke($ticket);
                $this->owner->assignments[] = [$ticketId, $userId];
                $this->owner->assignmentEmails++;
                return $ticket;
            }
        };
    }

    public function resolve(string $class): object {
        return match ($class) {
            'OCA\\Ticketcheck\\Service\\PermissionService' => $this->permissions,
            'OCA\\Ticketcheck\\Db\\TicketMapper' => $this->tickets,
            'OCA\\Ticketcheck\\Db\\CommentMapper' => $this->comments,
            'OCA\\Ticketcheck\\Service\\TicketService' => $this->service,
            'OCA\\Ticketcheck\\Service\\UserValidationService' => new class {
                public function validateUserForAssignment(string $uid, int $projectId): array { return ['valid' => $uid === 'bob', 'reason' => 'not assignable']; }
            },
            'OCA\\Ticketcheck\\Db\\HelpdeskCustomerMapper' => new class {
                public function find(int $id): object { return new TicketNoteFakeCustomer($id); }
            },
            default => throw new \LogicException('Unexpected TicketCheck service: ' . $class),
        };
    }

    public function resolveCustomer(string $class): object {
        return match ($class) {
            'OCA\\CustomerCheck\\Service\\AccessControlService' => new class {
                public function canUseApp(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\CustomerCheck\\Service\\WorkspaceAccessService' => new class {
                public function assertCapability(string $uid, int $workspaceId, string $capability, bool $changeSelection = false): void {}
                public function requireWorkspace(int $workspaceId): object { return new class { public function getId(): int { return 9; } public function getName(): string { return 'Default'; } }; }
            },
            'OCA\\CustomerCheck\\Service\\CompanyService' => new class {
                public function get(int $id): object { return new TicketNoteFakeCompany($id); }
                public function lockRow(int $id): void {}
            },
            default => throw new \LogicException('Unexpected CustomerCheck service: ' . $class),
        };
    }
}

final class TicketNoteFakeTicket {
    public function __construct(private int $id, private ?string $assignedTo = null) {}
    public function getId(): int { return $this->id; }
    public function getTicketNumber(): string { return 'TC-' . str_pad((string)$this->id, 5, '0', STR_PAD_LEFT); }
    public function getTitle(): string { return 'Access request'; }
    public function getCustomerId(): int { return 31; }
    public function getProjectId(): int { return 5; }
    public function getAssignedTo(): ?string { return $this->assignedTo; }
    public function getStatus(): string { return 'IN_PROGRESS'; }
}

final class TicketNoteFakeCustomer {
    public function __construct(private int $id) {}
    public function getName(): string { return 'Acme Ticket Customer'; }
    public function getEmail(): string { return 'support@example.test'; }
}

final class TicketNoteFakeCompany {
    public function __construct(private int $id) {}
    public function getId(): int { return $this->id; }
    public function getWorkspaceId(): int { return 9; }
    public function getTcCustomerId(): int { return 31; }
    public function getName(): string { return 'Acme Ltd'; }
    public function isArchived(): bool { return false; }
}

final class TicketNoteFakeComment {
    public function __construct(private int $id, private int $ticketId, private bool $internal, private ?string $content = null) {}
    public function getId(): int { return $this->id; }
    public function getTicketId(): int { return $this->ticketId; }
    public function getIsInternal(): bool { return $this->internal; }
    public function getDeletedAt(): ?\DateTime { return null; }
    public function getAuthorName(): string { return 'Agent'; }
    public function getContent(): string { return $this->content ?? ($this->internal ? 'Internal note' : 'Visible reply'); }
    public function getCreatedAt(): \DateTime { return new \DateTime('2026-12-03T10:00:00+00:00'); }
}
