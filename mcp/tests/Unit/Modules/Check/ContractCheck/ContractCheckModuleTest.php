<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ContractCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\ContractCheckModule;
use OCA\Mcp\Modules\Check\ContractCheck\ContractCheckToolCatalog;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckDrafts;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\CreateContractDraft;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ContractCheckModuleTest extends TestCase {
    use AssertsReadablePlans;

    public function testManagerApprovesTheDisplayedDraftOnceAndReplayChecksCurrentPermissions(): void {
        $service = new class {
            public bool $manager = true;
            public array $creates = [];
            public array $reads = [];

            public function hasAppAccess(string $uid): bool {
                return $uid === 'alice';
            }

            public function canEdit(string $uid): bool {
                return $this->manager && $uid === 'alice';
            }

            public function create(array $data, string $uid): object {
                $this->creates[] = [$data, $uid];
                return new class {
                    public function toArray(): array {
                        return ['id' => 17, 'status' => 'draft', 'notes' => 'private'];
                    }
                };
            }

            public function getForUser(int $id, string $uid): object {
                $this->reads[] = [$id, $uid];
                return new \stdClass();
            }
        };
        $module = $this->build($service);
        $tool = 'contractcheck_create_contract_draft';
        $arguments = ['title' => 'Renewal', 'endDate' => '2027-01-15', 'noticeValue' => 2, 'noticeUnit' => 'months'];
        $plan = $module->preview($tool, $arguments, 'alice');
        $transitions = [];
        foreach ([
            'activate' => ['draft', 'active'], 'terminate' => ['active', 'terminated'],
            'archive' => ['terminated', 'archived'], 'reopen' => ['archived', 'active'],
        ] as $action => [$before, $after]) {
            $id = 'contractcheck_' . $action . '_contract';
            $transitions[$id] = ['action' => $id, 'target' => ['id' => 17, 'title' => 'Renewal', 'revision' => 3],
                'before' => ['status' => $before], 'after' => ['status' => $after, 'terminatedAt' => '2026-12-10']];
        }
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            $tool => $plan,
            'contractcheck_update_contract' => [
                'target' => ['id' => 17, 'title' => 'Renewal', 'revision' => 3],
                'before' => ['title' => 'Renewal', 'refNo' => null, 'endDate' => '2027-01-15', 'notes' => null],
                'after' => ['title' => 'Renewed', 'refNo' => null, 'endDate' => '2027-01-15', 'notes' => null],
            ],
            'contractcheck_link_document' => [
                'target' => ['contractId' => 17, 'title' => 'Renewal'],
                'after' => ['fileId' => 24, 'name' => 'signed.pdf', 'kind' => 'contract'],
            ],
            'contractcheck_unlink_document' => [
                'target' => ['contractId' => 17, 'title' => 'Renewal'],
                'before' => ['id' => 5, 'fileId' => 24, 'kind' => 'contract', 'name' => 'signed.pdf'],
                'after' => ['linked' => false],
            ],
            'contractcheck_create_review_task' => [
                'contract' => ['id' => 17, 'revision' => 3],
                'task' => ['summary' => 'Review contract: Renewal'],
                'calendar' => ['path' => '/remote.php/dav/calendars/alice/work/'],
                'shared' => [],
            ],
        ] + $transitions);
        self::assertSame('restricted', $plan['after']['scope']);
        self::assertSame('alice', $plan['after']['ownerUid']);
        self::assertSame([], $service->creates);

        $confirmed = array_reverse($arguments, true) + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['id' => 17, 'status' => 'draft'], $result['contract']);
        self::assertSame([[$plan['after'], 'alice']], $service->creates);
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(['contract_id' => 17], $result['operation']['resource_refs']);
        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $service->creates);
        self::assertSame([[17, 'alice'], [17, 'alice'], [17, 'alice']], $service->reads);

        $service->manager = false;
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->call($tool, $confirmed, 'alice');
    }

    private function build(object $service): ContractCheckModule {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ContractCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users->method('get')->willReturn($user);
        $native = new ContractCheckNativeServices(static fn (): object => $service);
        $access = new ContractCheckAccess($apps, $users, $native);

        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $factories = array_fill_keys(array_keys(ContractCheckToolCatalog::definitions()), static fn () => throw new \LogicException('Read factory unused'));
        $factories['contractcheck_create_contract_draft'] = static fn () => new CreateContractDraft($writer, new ContractCheckDrafts($access, $native));
        return new ContractCheckModule($factories, $access);
    }
}
