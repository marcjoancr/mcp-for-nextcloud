<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\KanzleiCheck;

use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\KanzleiCheck\Access\KanzleiCheckAccess;
use OCA\Mcp\Modules\Check\KanzleiCheck\Integration\KanzleiCheckNativeServices;
use OCA\Mcp\Modules\Check\KanzleiCheck\KanzleiCheckModule;
use OCA\Mcp\Modules\Check\KanzleiCheck\Reading\KanzleiCheckReader;
use OCA\Mcp\Modules\Check\KanzleiCheck\Tools\CreateDocumentRequest;
use OCA\Mcp\Modules\Check\KanzleiCheck\Tools\ListDocumentRequests;
use OCA\Mcp\Modules\Check\KanzleiCheck\Tools\PrepareDocumentRequest;
use OCA\Mcp\Modules\Check\KanzleiCheck\Writing\KanzleiCheckDocumentRequests;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class KanzleiCheckDocumentRequestWriteTest extends TestCase {
    use AssertsReadablePlans;

    public function testCreatesVisibleOpenRequestAndReplayDoesNotDuplicateNativeAuditOrReminderSetup(): void {
        [$module, $native] = $this->fixture();
        $tool = 'kanzleicheck_create_document_request';
        $args = ['organisationId' => 17, 'title' => 'Year end records', 'deadline' => '2027-01-15',
            'items' => [['label' => 'Bank statement', 'kind' => 'upload'], ['label' => 'Confirm balance', 'kind' => 'confirm']]];
        $plan = $module->call($tool, $args, 'alice')['structuredContent'];
        self::assertStringContainsString('visible to organisation users', strtolower($module->renderPlan($tool, $plan)));
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertSame([], $native->created);
        $confirmed = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];

        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(26, $result['requestId']);
        self::assertSame([['alice', 17, ['title' => 'Year end records', 'items' => $args['items'], 'deadline' => '2027-01-15']]], $native->created);
        self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
        self::assertCount(1, $native->created);
    }

    private function fixture(): array {
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(KanzleiCheckNativeServices::VERSION);
        $native = new KanzleiCheckWriteNativeFixture();
        $services = new KanzleiCheckNativeServices(static fn (string $class): object => $native);
        $access = new KanzleiCheckAccess($apps, $users, $services);
        $reader = new KanzleiCheckReader($access, $services);
        $sqlite = new SqliteDatabase($this, [new \OCA\Mcp\Migration\Version002700Date20261107000000()]);
        $db = $sqlite->connection();
        $states = new \OCA\Mcp\Mcp\Confirmation\PlanState((new InMemoryConfig())->mock($this));
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $journal = new \OCA\Mcp\Mcp\Operations\OperationJournal(new \OCA\Mcp\Db\OperationsMapper($db), $states, new \OCA\Mcp\OAuth\ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $requests = new KanzleiCheckDocumentRequests($access, $services);
        return [new KanzleiCheckModule([
            'kanzleicheck_list_document_requests' => static fn () => new ListDocumentRequests($reader),
            'kanzleicheck_prepare_document_request' => static fn () => new PrepareDocumentRequest($reader),
            'kanzleicheck_create_document_request' => static fn () => new CreateDocumentRequest($writes, $requests),
        ], $access), $native];
    }
}

final class KanzleiCheckWriteNativeFixture {
    public array $created = [];
    public function isStaff(string $uid): bool { return $uid === 'alice'; }
    public function isAppAdmin(string $uid): bool { return false; }
    public function orgsForUser(string $uid): array { return $uid === 'alice' ? [17] : []; }
    public function find(int $id): ?object { return in_array($id, [17, 26], true) ? $this : null; }
    public function findByOrg(int $id, string $state, int $limit): array { return []; }
    public function getId(): int { return 26; }
    public function getOrgId(): int { return 17; }
    public function getState(): string { return 'open'; }
    public function getDeadline(): ?\DateTimeImmutable { return new \DateTimeImmutable('2027-01-15'); }
    public function create(string $actor, int $orgId, array $data): object {
        $this->created[] = [$actor, $orgId, $data];
        return $this;
    }
}
