<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\DefectCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\DefectCheck\Access\DefectCheckAccess;
use OCA\Mcp\Modules\Check\DefectCheck\DefectCheckModule;
use OCA\Mcp\Modules\Check\DefectCheck\DefectCheckToolCatalog;
use OCA\Mcp\Modules\Check\DefectCheck\Integration\DefectCheckNativeServices;
use OCA\Mcp\Modules\Check\DefectCheck\Reading\DefectCheckReader;
use OCA\Mcp\Modules\Check\DefectCheck\Tools\SubmitReport;
use OCA\Mcp\Modules\Check\DefectCheck\Writing\DefectCheckSubmissions;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

final class DefectCheckModuleTest extends TestCase {
    use AssertsReadablePlans;

    public function testLostSubmissionResponseRecoversTheReportWithoutSubmittingAgain(): void {
        [$module, $native] = $this->fixture();
        $tool = 'defectcheck_submit_report';
        $arguments = ['slug' => 'reporting', 'schemaVersion' => 3, 'answers' => [['key' => 'summary', 'value' => 'Broken lock']]];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertSame(0, $native->submissions);
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $first = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame('uncertain', $first['operation']['state']);
        self::assertSame(['id' => 8, 'referenceCode' => 'DF-8', 'ticketCreated' => true], $first['report']);
        $replay = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(['id' => 8, 'referenceCode' => 'DF-8', 'ticketCreated' => true], $replay['report']);
        self::assertSame(1, $native->submissions);

        $native->permitted = false;
        $this->expectException(ToolFailure::class);
        $module->call($tool, $confirmed, 'alice');
    }

    public function testStockFacadeLeavesOnlyReadToolsVisible(): void {
        [$module, $native] = $this->fixture();
        $native->facade = false;
        self::assertSame(['defectcheck_list_published_forms', 'defectcheck_read_published_form',
            'defectcheck_read_linked_ticket'], array_column($module->definitions(), 'name'));
    }

    private function fixture(): array {
        $database = new SqliteDatabase($this, [new Version002700Date20261107000000()]);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new OperationJournal(new OperationsMapper($database->connection()),
            $states, new ConnectionContext(), $clock, new OperationActors());
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $session = $this->createStub(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturnMap([['defectcheck', '1.0.2'], ['ticketcheck', '2.7.0']]);
        $native = new DefectCheckFixture();
        $services = new DefectCheckNativeServices(static fn (): object => $native);
        $access = new DefectCheckAccess($apps, $users, $session, $services);
        $tickets = new TicketCheckAccess($apps, $users, $session, new TicketCheckNativeServices(static fn (): object => $native));
        $request = $this->createStub(IRequest::class);
        $request->method('getRemoteAddress')->willReturn('127.0.0.1');
        $writer = new DefectCheckSubmissions($access, $tickets, new DefectCheckReader($access, $services, $tickets), $services,
            $request, $states, $journal, static fn (): bool => true);
        $factories = array_fill_keys(array_keys(DefectCheckToolCatalog::definitions()), static fn () => throw new \LogicException('Metadata only'));
        $factories['defectcheck_submit_report'] = static fn () => new SubmitReport($writer);
        return [new DefectCheckModule($factories, $access, canSubmit: $services->canSubmit(...)), $native];
    }
}

final class DefectCheckFixture {
    public bool $permitted = true;
    public bool $facade = true;
    public int $submissions = 0;
    private ?string $submittedKey = null;

    public function isAppAdmin(string $uid): bool { return $this->permitted && $uid === 'alice'; }
    public function isGuest(): bool { return false; }
    public function isAgent(): bool { return true; }
    public function canViewHelpdeskOverview(string $uid): bool { return $uid === 'alice'; }
    public function isAvailable(): bool { return $this->facade; }
    public function getPublic(string $slug): object { return $this; }
    public function getId(): int { return 7; }
    public function getSlug(): string { return 'reporting'; }
    public function getSchemaVersion(): int { return 3; }
    public function findByFormId(int $id): array { return [$this]; }
    public function getType(): string { return 'text'; }
    public function getFieldKey(): string { return 'summary'; }
    public function validate(array $fields, array $answers): array { return $answers; }
    public function getSubmitPerIpHour(): int { return 10; }
    public function assertUnderLimit(string $scope, string $address, int $limit): void {}

    public function submit(object $form, array $input, string $remote): array {
        $this->submissions++;
        $this->submittedKey = $input['idempotencyKey'];
        TestCase::assertSame(['summary' => 'Broken lock'], $input['answers']);
        throw new \RuntimeException('Native response was lost.');
    }

    public function findByIdempotencyKey(int $id, string $key): ?object {
        return $id === 7 && $key === $this->submittedKey ? new class {
            public function getId(): int { return 8; }
            public function getTicketId(): int { return 10; }
            public function getReferenceCode(): string { return 'DF-8'; }
        } : null;
    }
}
