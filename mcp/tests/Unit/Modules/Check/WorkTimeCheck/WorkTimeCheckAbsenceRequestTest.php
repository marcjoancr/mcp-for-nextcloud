<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\WorkTimeCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\WorkTimeCheckToolDefinition;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Writing\WorkTimeCheckAbsenceRequests;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class WorkTimeCheckAbsenceRequestTest extends TestCase {
    public function testConfirmedAbsenceUsesNativeWorkflowOnceAndShowsAutoApprovalBeforeConfirmation(): void {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $native = new AbsenceRequestNativeFixture();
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
        $writer = new WorkTimeCheckAbsenceRequests($states, $journal, $access, $services, static fn (): bool => true);
        $tool = WorkTimeCheckToolDefinition::requestOwnAbsence();
        $arguments = ['type' => 'vacation', 'startDate' => '2026-12-24', 'endDate' => '2026-12-28', 'reason' => 'Family holiday'];

        $plan = $writer->preview($tool, $arguments, 'alice');
        self::assertSame('auto_approved_if_native_policy_unchanged', $plan['nativeOutcome']);
        self::assertStringContainsString('may auto-approve', \OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckPlanRenderer::ownAbsence($plan));
        self::assertSame([], $native->requests);

        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $writer->execute($tool, $confirmed, 'alice');
        self::assertSame([
            'absenceId' => 72,
            'type' => 'vacation',
            'startDate' => '2026-12-24',
            'endDate' => '2026-12-28',
            'days' => 3.0,
            'status' => 'approved',
        ], $result['absence']);
        self::assertCount(1, $native->requests);
        self::assertSame(['vacation', '2026-12-24', '2026-12-28', 'Family holiday'], $native->requests[0]);
        self::assertSame(['absence_id' => 72], $result['operation']['resource_refs']);

        $retry = $writer->execute($tool, $confirmed, 'alice');
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->requests);
    }
}

final class AbsenceRequestNativeFixture {
    public array $requests = [];

    public function resolve(string $class): object {
        return match ($class) {
            'OCP\\IRequest' => new class { public function getHeader(string $name): string { return 'Bearer test'; } },
            'OCA\\ArbeitszeitCheck\\Service\\LicenseService' => new class { public function isMobilePlanActive(): bool { return true; } },
            'OCA\\ArbeitszeitCheck\\Service\\MobileSeatService' => new class { public function isUserAllowed(string $uid): bool { return true; } },
            'OCA\\ArbeitszeitCheck\\Service\\PermissionService' => new class {
                public function isUserAllowedByAccessGroups(string $uid): bool { return $uid === 'alice'; }
            },
            'OCA\\ArbeitszeitCheck\\Service\\TeamResolverService' => new class {
                public function hasAssignableManagerForEmployee(string $uid): bool { return false; }
            },
            'OCA\\ArbeitszeitCheck\\Service\\AbsenceService' => new class($this) {
                public function __construct(private AbsenceRequestNativeFixture $owner) {}
                public function createAbsence(array $data, string $uid): object {
                    $this->owner->requests[] = [$data['type'], $data['start_date'], $data['end_date'], $data['reason'] ?? ''];
                    return new class {
                        public function getId(): int { return 72; }
                        public function getUserId(): string { return 'alice'; }
                        public function getType(): string { return 'vacation'; }
                        public function getStartDate(): \DateTime { return new \DateTime('2026-12-24'); }
                        public function getEndDate(): \DateTime { return new \DateTime('2026-12-28'); }
                        public function getDays(): float { return 3.0; }
                        public function getStatus(): string { return 'approved'; }
                    };
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}
