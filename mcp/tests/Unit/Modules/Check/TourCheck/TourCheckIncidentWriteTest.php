<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\TourCheck;

use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Modules\Check\TourCheck\Access\TourCheckAccess;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckNativeServices;
use OCA\Mcp\Modules\Check\TourCheck\Presentation\TourCheckResult;
use OCA\Mcp\Modules\Check\TourCheck\Reading\TourCheckReader;
use OCA\Mcp\Modules\Check\TourCheck\Tools\CreateIncident;
use OCA\Mcp\Modules\Check\TourCheck\Tools\PrepareIncident;
use OCA\Mcp\Modules\Check\TourCheck\Tools\ReadRoundSummary;
use OCA\Mcp\Modules\Check\TourCheck\TourCheckModule;
use OCA\Mcp\Modules\Check\TourCheck\TourCheckToolCatalog;
use OCA\Mcp\Modules\Check\TourCheck\Writing\TourCheckIncidentSubmission;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class TourCheckIncidentWriteTest extends TestCase {
    use AssertsReadablePlans;

    public function testNativeIncidentAndFlowAdmissionAreReservedOnceAndReplayOnlyReconciles(): void {
        [$module, $native] = $this->fixture();
        $tool = 'tourcheck_create_incident';
        $args = ['siteId' => 4, 'roundId' => 12, 'category' => 'safety', 'severity' => 'critical', 'note' => 'Door forced open'];
        $plan = $module->call($tool, $args, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertStringContainsString('compliance journal', strtolower($module->renderPlan($tool, $plan)));
        $confirmed = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];

        $native->grantAllowed = false;
        try {
            $module->call($tool, $confirmed, 'alice');
            self::fail('Fresh scoped grant must be checked at confirmation time.');
        } catch (\OCA\Mcp\Mcp\Operations\BeforeEffectFailure $failure) {
            self::assertSame(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::FORBIDDEN, $failure->getMessage());
        }
        self::assertSame([], $native->incidentService->creates);
        $native->grantAllowed = true;

        $native->incidentService->failAfterCommit = true;
        $first = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame('uncertain', $first['operation']['state']);
        self::assertTrue($first['reconciliation']['nativeIncidentFound']);
        self::assertSame(91, $first['reconciliation']['incidentId']);
        self::assertSame(1, count($native->incidentService->creates));
        self::assertSame(4, $native->appAccessCalls, 'MCP and native ACLs must be rechecked before the native mutation.');

        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertTrue($retry['reconciliation']['nativeIncidentFound']);
        self::assertSame(91, $retry['reconciliation']['incidentId']);
        self::assertSame(1, count($native->incidentService->creates), 'A retry may inspect the stable native id but must not run create or Flow again.');
    }

    private function fixture(): array {
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(TourCheckNativeServices::VERSION);
        $native = new TourCheckWriteNativeFixture();
        $services = new TourCheckNativeServices($native->resolve(...));
        $access = new TourCheckAccess($apps, $users, $session, $services);
        $reader = new TourCheckReader($access, $services);
        $sqlite = new SqliteDatabase($this, [new \OCA\Mcp\Migration\Version002700Date20261107000000()]);
        $db = $sqlite->connection();
        $states = new \OCA\Mcp\Mcp\Confirmation\PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new \OCA\Mcp\Db\OperationsMapper($db), $states, new \OCA\Mcp\OAuth\ConnectionContext(), $clock, new OperationActors());
        $freshGrant = static fn (array $definition, string $uid): bool => $uid === 'alice' && $native->grantAllowed;
        $submission = new TourCheckIncidentSubmission($access, $services, $states, $journal, $freshGrant);
        $factories = [];
        foreach (TourCheckToolCatalog::classes() as $toolClass) {
            $name = $toolClass::definition()->name;
            $factories[$name] = match ($name) {
                'tourcheck_read_round_summary' => static fn () => new ReadRoundSummary($reader),
                'tourcheck_prepare_incident' => static fn () => new PrepareIncident($reader),
                'tourcheck_create_incident' => static fn () => new CreateIncident($submission),
                default => throw new \LogicException('Unexpected TourCheck test tool: ' . $name),
            };
        }
        return [new TourCheckModule($factories, $access), $native];
    }
}

final class TourCheckWriteNativeFixture {
    public int $appAccessCalls = 0;
    public bool $grantAllowed = true;
    public TourCheckWriteIncidentService $incidentService;
    private object $acl;
    private object $sites;
    private object $rounds;
    private object $incidents;

    public function __construct() {
        $this->incidentService = new TourCheckWriteIncidentService($this);
        $this->acl = new class($this) {
            public function __construct(private TourCheckWriteNativeFixture $owner) {}
            public function assertAppAccess(): string { $this->owner->appAccessCalls++; return 'alice'; }
        };
        $this->sites = new class {
            public function getVisible(int $id): object {
                if ($id !== 4) throw new \RuntimeException('site not visible');
                return new TourCheckWriteSite();
            }
        };
        $this->rounds = new class {
            public function getVisible(int $id): object {
                if ($id !== 12) throw new \RuntimeException('round not visible');
                return new TourCheckWriteRound();
            }
        };
        $this->incidents = new class($this) {
            public function __construct(private TourCheckWriteNativeFixture $owner) {}
            public function findByClientId(string $cid): ?TourCheckWriteIncident {
                return $this->owner->incidentService->incident?->getClientIncidentId() === $cid ? $this->owner->incidentService->incident : null;
            }
        };
    }

    public function resolve(string $class): object {
        return match ($class) {
            'OCA\TourCheck\Service\AccessControlService' => $this->acl,
            'OCA\TourCheck\Service\SiteService' => $this->sites,
            'OCA\TourCheck\Service\RoundService' => $this->rounds,
            'OCA\TourCheck\Service\IncidentService' => $this->incidentService,
            'OCA\TourCheck\Db\IncidentMapper' => $this->incidents,
            default => throw new \LogicException('Unexpected TourCheck service: ' . $class),
        };
    }
}

final class TourCheckWriteSite { public function getId(): int { return 4; } }
final class TourCheckWriteRound { public function getId(): int { return 12; } public function getSiteId(): int { return 4; } }

final class TourCheckWriteIncident {
    public function __construct(private int $id, private int $siteId, private string $cid) {}
    public function getId(): int { return $this->id; }
    public function getSiteId(): int { return $this->siteId; }
    public function getClientIncidentId(): string { return $this->cid; }
}

final class TourCheckWriteIncidentService {
    public array $creates = [];
    public bool $failAfterCommit = false;
    public ?TourCheckWriteIncident $incident = null;
    public function __construct(private TourCheckWriteNativeFixture $owner) {}
    public function create(int $siteId, array $data, ?string $actorUid = null): TourCheckWriteIncident {
        $this->owner->appAccessCalls++;
        $this->creates[] = [$siteId, $data, $actorUid];
        $this->incident = new TourCheckWriteIncident(91, $siteId, $data['client_incident_id']);
        if ($this->failAfterCommit) throw new \RuntimeException('simulated lost post-commit outcome');
        return $this->incident;
    }
    public function get(int $id): TourCheckWriteIncident { return $this->incident; }
}
