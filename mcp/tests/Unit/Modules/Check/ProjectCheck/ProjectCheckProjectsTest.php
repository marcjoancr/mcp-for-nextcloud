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
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckProjects;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCP\IDBConnection;
use OCP\DB\IResult;
use PHPUnit\Framework\TestCase;

final class ProjectCheckProjectsTest extends TestCase {
    public function testCreateUsesAnExistingCustomerAndNativeProjectDefaults(): void {
        [$projects, $native] = $this->build('alice');

        $plan = $projects->createSnapshot(['customerId' => 7, 'name' => 'Launch'], 'alice', false);

        self::assertSame(['customerId' => 7, 'customerName' => 'Acme'], $plan['target']);
        self::assertSame(['name' => 'Launch', 'short_description' => '', 'detailed_description' => '',
            'customer_id' => 7, 'project_type' => 'client', 'status' => 'Active'], $plan['after']);
        self::assertSame(0, $native->projects->creates);
    }

    public function testCreateRefusesToUseANativeSessionForAnotherActor(): void {
        [$projects, $native] = $this->build('bob');

        try {
            $projects->createSnapshot(['customerId' => 7, 'name' => 'Launch'], 'alice', false);
            self::fail('Mismatched native sessions must not create projects.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        self::assertSame(0, $native->customers->reads);
    }

    public function testStatusSnapshotEnforcesNativeTransitionBeforeConfirmation(): void {
        [$projects] = $this->build('alice');
        $plan = $projects->statusSnapshot(['projectId' => 17, 'status' => 'Completed'], 'alice', false);
        self::assertSame(['status' => 'Active'], $plan['before']);
        self::assertSame(['status' => 'Completed'], $plan['after']);

        try {
            $projects->statusSnapshot(['projectId' => 17, 'status' => 'Unknown'], 'alice', false);
            self::fail('A disallowed transition must be rejected before confirmation.');
        } catch (ToolFailure $failure) {
            self::assertSame('ProjectCheck does not allow the status transition from Active to Unknown.', $failure->getMessage());
        }
    }

    public function testStatusSnapshotCoversNativeStatusTransitionMatrix(): void {
        [$projects, $native] = $this->build('alice');
        $transitions = [
            'Active' => ['On Hold', 'Completed', 'Cancelled', 'Archived'],
            'On Hold' => ['Active', 'Completed', 'Cancelled', 'Archived'],
            'Archived' => ['Active', 'On Hold'],
            'Completed' => [],
            'Cancelled' => [],
        ];

        foreach ($transitions as $from => $targets) {
            $native->projects->status = $from;
            foreach (['Active', 'On Hold', 'Completed', 'Cancelled', 'Archived'] as $to) {
                if ($from === 'Completed' || $from === 'Cancelled') {
                    try {
                        $projects->statusSnapshot(['projectId' => 17, 'status' => $to], 'alice', false);
                        self::fail("A {$from} project must not permit status changes.");
                    } catch (ToolFailure $failure) {
                        self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
                    }
                    continue;
                }

                try {
                    $plan = $projects->statusSnapshot(['projectId' => 17, 'status' => $to], 'alice', false);
                    self::assertContains($to, $targets, "Unexpected transition {$from} → {$to} accepted.");
                    self::assertSame(['status' => $from], $plan['before']);
                } catch (ToolFailure $failure) {
                    self::assertNotContains($to, $targets, "Allowed transition {$from} → {$to} rejected.");
                    self::assertSame("ProjectCheck does not allow the status transition from {$from} to {$to}.", $failure->getMessage());
                }
            }
        }
    }

    public function testStatusSnapshotUsesNativeRolePermissionAndDoesNotGrantItToTeamRoles(): void {
        foreach (['manager', 'reader'] as $uid) {
            [$projects] = $this->build($uid);
            try {
                $projects->statusSnapshot(['projectId' => 17, 'status' => 'Completed'], $uid, false);
                self::fail("A {$uid} team role must not gain native project status rights.");
            } catch (ToolFailure $failure) {
                self::assertSame(ToolFailure::FORBIDDEN, $failure->getMessage());
            }
        }
    }

    public function testStatusSnapshotHidesProjectsOutsideTheUsersAccessScope(): void {
        [$projects] = $this->build('outsider');

        $this->expectException(ToolFailure::class);
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $projects->statusSnapshot(['projectId' => 17, 'status' => 'Completed'], 'outsider', false);
    }

    public function testStatusAuthorizationRechecksVisibilityAfterMovingToFinalState(): void {
        [$projects, $native] = $this->build('alice');
        $arguments = ['projectId' => 17, 'status' => 'Completed'];

        self::assertTrue($native->projects->canUserChangeProjectStatus('alice', 17));
        $projects->statusAuthorize($arguments, 'alice', []);
        $native->projects->status = 'Completed';
        self::assertFalse($native->projects->canUserChangeProjectStatus('alice', 17));

        $projects->statusAuthorize($arguments, 'alice', ['projectcheck_project_id' => 17]);
    }

    public function testStatusAuthorizationRejectsAReceiptForAnotherProject(): void {
        [$projects] = $this->build('alice');

        $this->expectException(ToolFailure::class);
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $projects->statusAuthorize(['projectId' => 17, 'status' => 'Completed'], 'alice', ['projectcheck_project_id' => 18]);
    }

    public function testConfirmedStatusSnapshotLocksAndRereadsTheNativeRow(): void {
        $result = $this->createStub(IResult::class);
        $result->method('fetch')->willReturn(['status' => 'Active']);
        $db = $this->createMock(IDBConnection::class);
        $db->expects(self::once())->method('executeQuery')
            ->with('SELECT status FROM *PREFIX*pc_projects WHERE id = ? FOR UPDATE', [17])
            ->willReturn($result);
        [$projects] = $this->build('alice', $db);

        $plan = $projects->statusSnapshot(['projectId' => 17, 'status' => 'Completed'], 'alice', true);

        self::assertSame(['status' => 'Active'], $plan['before']);
    }

    private function build(string $sessionUid, ?IDBConnection $db = null): array {
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $user->method('getUID')->willReturn('alice');
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $session = $this->createStub(IUserSession::class);
        $sessionUser = $this->createStub(IUser::class);
        $sessionUser->method('getUID')->willReturn($sessionUid);
        $session->method('getUser')->willReturn($sessionUser);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ProjectCheckNativeServices::VERSION);

        $native = new ProjectCheckProjectsTestServices();
        $services = new ProjectCheckNativeServices($native->resolve(...));
        return [new ProjectCheckProjects(new ProjectCheckAccess($apps, $users, $services, $session), $services, $db ?? $this->createStub(IDBConnection::class)), $native];
    }
}

final class ProjectCheckProjectsTestServices {
    public object $projects;
    public object $customers;
    public function __construct() {
        $this->projects = new class {
            public int $creates = 0;
            public string $status = 'Active';
            public function canUseApp(string $uid): bool { return in_array($uid, ['alice', 'manager', 'reader', 'outsider'], true); }
            public function canUserCreateProject(string $uid): bool { return $uid === 'alice'; }
            public function canUserAccessProject(string $uid, int $id): bool { return in_array($uid, ['alice', 'manager', 'reader'], true) && $id === 17; }
            public function canUserDeleteProject(string $uid, int $id): bool { return $uid === 'alice' && $id === 17; }
            public function canUserChangeProjectStatus(string $uid, int $id): bool { return $uid === 'alice' && $id === 17 && !in_array($this->status, ['Completed', 'Cancelled'], true); }
            public function getAllowedStatusTargets(string $status): array {
                return [
                    'Active' => ['On Hold', 'Completed', 'Cancelled', 'Archived'],
                    'On Hold' => ['Active', 'Completed', 'Cancelled', 'Archived'],
                    'Archived' => ['Active', 'On Hold'],
                    'Completed' => [],
                    'Cancelled' => [],
                ][$status] ?? [];
            }
            public function getProject(int $id): ?object { return $id === 17 ? new ProjectCheckProjectsTestProject($this->status) : null; }
            public function createProject(array $data): object { $this->creates++; return new ProjectCheckProjectsTestProject(); }
        };
        $this->customers = new class {
            public int $reads = 0;
            public function canUserViewCustomer(string $uid, int $id): bool { return $uid === 'alice' && $id === 7; }
            public function getCustomer(int $id): ?object { $this->reads++; return $id === 7 ? new ProjectCheckProjectsTestCustomer() : null; }
        };
    }
    public function resolve(string $class): object {
        return match ($class) {
            'OCA\\ProjectCheck\\Service\\AccessControlService' => $this->projects,
            'OCA\\ProjectCheck\\Service\\ProjectService' => $this->projects,
            'OCA\\ProjectCheck\\Service\\CustomerService' => $this->customers,
            default => throw new \LogicException('Unexpected ProjectCheck native service.'),
        };
    }
}

final class ProjectCheckProjectsTestCustomer {
    public function getId(): int { return 7; }
    public function getName(): string { return 'Acme'; }
}

final class ProjectCheckProjectsTestProject {
    public function __construct(private string $status = 'Active') {}
    public function getId(): int { return 17; }
    public function getName(): string { return 'Build'; }
    public function getStatus(): string { return $this->status; }
    public function getProjectType(): string { return 'client'; }
}
