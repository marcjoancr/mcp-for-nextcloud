<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ExpenseCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckModule;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckToolCatalog;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\CreateOwnExpenseDraft;
use OCA\Mcp\Modules\Check\ExpenseCheck\Writing\ExpenseCheckDrafts;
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

final class ExpenseCheckDraftTest extends TestCase {
    use AssertsReadablePlans;

    public function testTheActorCanConfirmOneDraftAndMustStillOwnItToReplay(): void {
        $service = new ExpenseDraftNativeFixture();
        $module = $this->build($service);
        $tool = 'expensecheck_create_own_expense_draft';
        $arguments = ['title' => ' Parking ', 'currency' => 'EUR'];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan]);
        self::assertSame(['title' => 'Parking', 'currency' => 'EUR', 'ownerUid' => 'alice'], $plan['after']);
        self::assertSame([], $service->creates);

        $confirmed = $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['id' => 17, 'claimNumber' => 'EXP-2026-00017', 'status' => 'draft', 'currency' => 'EUR'], $result['claim']);
        self::assertSame([['alice', 'Parking', 'EUR']], $service->creates);
        self::assertSame(['claim_id' => 17], $result['operation']['resource_refs']);
        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $service->creates);

        $service->claimOwner = 'bob';
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $module->call($tool, $confirmed, 'alice');
    }

    private function build(ExpenseDraftNativeFixture $service): ExpenseCheckModule {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ExpenseCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users->method('get')->willReturn($user);
        $native = new ExpenseCheckNativeServices(static fn (): object => $service);
        $access = new ExpenseCheckAccess($apps, $users, $native);

        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $factories = array_fill_keys(array_keys(ExpenseCheckToolCatalog::definitions()), static fn () => throw new \LogicException('Read factory unused'));
        $factories['expensecheck_create_own_expense_draft'] = static fn () => new CreateOwnExpenseDraft($writer, new ExpenseCheckDrafts($access, $native));
        return new ExpenseCheckModule($factories, $access);
    }
}

final class ExpenseDraftNativeFixture {
    public string $claimOwner = 'alice';
    public array $creates = [];

    public function canUseApp(string $uid): bool {
        return $uid === 'alice';
    }

    public function createDraft(string $uid, string $title, string $currency): object {
        $this->creates[] = [$uid, $title, $currency];
        return $this->findByIdRaw(17) ?? throw new \LogicException('Missing claim');
    }

    public function findByIdRaw(int $id): ?object {
        return $id === 17 ? $this : null;
    }

    public function getId(): int { return 17; }
    public function getUserId(): string { return $this->claimOwner; }
    public function getClaimNo(): string { return 'EXP-2026-00017'; }
    public function getStatus(): string { return 'draft'; }
    public function getCurrency(): string { return 'EUR'; }
}
