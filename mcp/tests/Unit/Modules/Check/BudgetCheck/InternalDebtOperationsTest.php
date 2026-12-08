<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Migration\Version003000Date20261208000000;
use OCA\Mcp\Migration\Version003000Date20261208001000;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckDebtAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtOperations;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtStore;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CancelInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalSettlement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReverseInternalSettlement;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class InternalDebtOperationsTest extends TestCase {
    private const NEW_DEBT = [
        'workspaceId' => 1,
        'title' => 'Equipment advance',
        'debtorId' => 'alex',
        'creditorId' => 'sam',
        'amountMinor' => 12005,
        'incurredOn' => '2026-12-01',
    ];

    public function testPaymentAndItsReceiptAreAtomicAndStaleApprovalNeedsANewPlan(): void {
        [$operations, $writes, $database] = $this->fixture();
        $create = new RecordInternalDebt($writes, $operations);
        $new = self::confirmed($create, self::NEW_DEBT);
        self::assertSame([], $database->rows('mcp_bc_debts'));
        $actor = new ToolContext('manager');
        $debt = $create->execute($new, $actor)['structuredContent'];
        $id = $debt['debt']['id'];
        self::assertGreaterThan(0, $id);
        self::assertSame($id, $debt['operation']['resource_refs']['debt_id']);
        self::assertTrue($create->execute($new, $actor)['structuredContent']['operation']['replayed']);

        $settle = new RecordInternalSettlement($writes, $operations);
        $payment = ['workspaceId' => 1, 'debtId' => $id, 'amountMinor' => 3002, 'paidOn' => '2026-12-03'];
        $first = self::confirmed($settle, $payment);
        $oldApproval = self::confirmed($settle, array_replace($payment, ['amountMinor' => 100]));
        $paid = $settle->execute($first, $actor)['structuredContent'];
        self::assertSame(9003, $paid['debt']['outstandingMinor']);
        self::assertTrue($settle->execute($first, $actor)['structuredContent']['operation']['replayed']);

        try {
            $settle->execute($oldApproval, $actor);
            self::fail('A different outstanding balance requires another confirmation.');
        } catch (PlanChanged) {
            self::assertCount(1, $database->rows('mcp_bc_settlements'));
        }
        $payment['amountMinor'] = 9003;
        $payment['paidOn'] = '2026-12-04';
        $closed = $settle->execute(self::confirmed($settle, $payment), $actor)['structuredContent'];
        self::assertSame('settled', $closed['debt']['status']);

        $firstPage = $operations->read(['workspaceId' => 1, 'debtId' => $id, 'limit' => 1], 'manager');
        self::assertSame([3002], array_column($firstPage['settlements'], 'amountMinor'));
        $lastPage = $operations->read(['workspaceId' => 1, 'debtId' => $id, 'afterId' => $firstPage['nextAfterId']], 'manager');
        self::assertSame([9003], array_column($lastPage['settlements'], 'amountMinor'));
        self::assertNull($lastPage['nextAfterId']);
    }

    public function testDebtLookupStaysInTheRequestedWorkspaceAndRequiresAManager(): void {
        [$operations, $writes] = $this->fixture();
        $create = new RecordInternalDebt($writes, $operations);
        $id = $create->execute(self::confirmed($create, self::NEW_DEBT), new ToolContext('manager'))['structuredContent']['debt']['id'];
        self::assertSame([], $operations->list(['workspaceId' => 2], 'manager')['debts']);

        foreach ([['workspaceId' => 2, 'debtId' => $id], ['workspaceId' => 1, 'debtId' => $id]] as $i => $request) {
            try {
                $operations->read($request, $i === 0 ? 'manager' : 'alex');
                self::fail('A debt cannot be read across workspaces or by a viewer.');
            } catch (ToolFailure $failure) {
                self::assertSame($i === 0 ? ToolFailure::NOT_FOUND : ToolFailure::FORBIDDEN, $failure->getMessage());
            }
        }
        $this->expectExceptionMessage(ToolFailure::NOT_FOUND);
        $create->preview(array_replace(self::NEW_DEBT, ['debtorId' => 'outsider']), new ToolContext('manager'));
    }

    public function testCancellationIsRecordedAndCanBeFiltered(): void {
        [$operations, $writes, $database] = $this->fixture();
        $actor = new ToolContext('manager');
        $create = new RecordInternalDebt($writes, $operations);
        $id = $create->execute(self::confirmed($create, self::NEW_DEBT), $actor)['structuredContent']['debt']['id'];
        $cancel = new CancelInternalDebt($writes, $operations);
        $arguments = ['workspaceId' => 1, 'debtId' => $id, 'reason' => 'Entered twice'];
        $result = $cancel->execute(self::confirmed($cancel, $arguments), $actor)['structuredContent']['debt'];
        self::assertSame('cancelled', $result['status']);
        self::assertSame(0, $result['outstandingMinor']);
        self::assertSame('Entered twice', $result['cancelReason']);
        self::assertSame('manager', $result['cancelledBy']);
        self::assertSame([], $database->rows('mcp_bc_settlements'));
        self::assertSame([], $operations->list(['workspaceId' => 1, 'status' => 'open'], 'manager')['debts']);
        self::assertSame([$id], array_column($operations->list(['workspaceId' => 1, 'status' => 'cancelled'], 'manager')['debts'], 'id'));
    }

    public function testSettlementCanBeReversedOnceWithAuditAndStableReplay(): void {
        [$operations, $writes] = $this->fixture();
        $actor = new ToolContext('manager');
        $create = new RecordInternalDebt($writes, $operations);
        $id = $create->execute(self::confirmed($create, self::NEW_DEBT), $actor)['structuredContent']['debt']['id'];
        $settle = new RecordInternalSettlement($writes, $operations);
        $payment = $settle->execute(self::confirmed($settle, [
            'workspaceId' => 1, 'debtId' => $id, 'amountMinor' => 3002, 'paidOn' => '2026-12-03',
        ]), $actor)['structuredContent']['settlement'];

        $reverse = new ReverseInternalSettlement($writes, $operations);
        $args = ['workspaceId' => 1, 'debtId' => $id, 'settlementId' => $payment['id'], 'reason' => 'Wrong amount entered'];
        $approved = self::confirmed($reverse, $args);
        $result = $reverse->execute($approved, $actor)['structuredContent'];
        self::assertSame(12005, $result['debt']['outstandingMinor']);
        self::assertSame($payment['id'], $result['reversal']['settlementId']);
        self::assertSame('manager', $result['reversal']['reversedBy']);
        self::assertSame('Wrong amount entered', $result['reversal']['reason']);
        self::assertTrue($reverse->execute($approved, $actor)['structuredContent']['operation']['replayed']);

        $read = $operations->read(['workspaceId' => 1, 'debtId' => $id], 'manager');
        self::assertSame(3002, $read['settlements'][0]['amountMinor']);
        self::assertSame('Wrong amount entered', $read['settlements'][0]['reversal']['reason']);
        try {
            $reverse->execute(self::confirmed($reverse, $args), $actor);
            self::fail('A settlement cannot be reversed twice under a new operation key.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::CONFLICT, $failure->getMessage());
        }
    }

    private static function confirmed(WriteTool $tool, array $arguments): array {
        $plan = $tool->preview($arguments, new ToolContext('manager'));
        return $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
    }

    private function fixture(): array {
        $database = new SqliteDatabase($this, [new Version002700Date20261107000000(), new Version003000Date20261208000000(), new Version003000Date20261208001000()]);
        $db = $database->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(BudgetCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturnCallback(function (string $uid): IUser {
            $user = $this->createStub(IUser::class);
            $user->method('isEnabled')->willReturn(true);
            $user->method('getUID')->willReturn($uid);
            return $user;
        });
        $native = new BudgetCheckNativeServices(static fn (string $name): object => match ($name) {
            'OCA\\BudgetCheck\\Service\\AccessControlService' => new class {
                public function canUseApp(string $uid): bool {
                    return true;
                }
                public function forgetPrivacyModeCache(int $id): void {}
                public function role(int $id, string $uid): ?string {
                    return in_array($uid, ['alex', 'sam'], true) ? 'viewer' : null;
                }
            },
            'OCA\\BudgetCheck\\Service\\WorkspaceService' => new class {
                public function getForUser(int $id, string $uid): array {
                    return [
                        'name' => 'Internal expenses', 'role' => $uid === 'manager' ? 'manager' : 'viewer',
                        'createdAt' => '2026-11-30 12:00:00', 'createdBy' => 'manager',
                        'isActive' => true, 'isClosed' => false, 'currencyCode' => 'EUR', 'currencyDecimals' => 2,
                    ];
                }
            },
        });
        $access = new BudgetCheckDebtAccess(new BudgetCheckAccess($apps, $users, $native), $native, $users);
        $ops = new InternalDebtOperations($access, new InternalDebtStore($db, $clock), $db, static function (): void {});
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        return [$ops, new CheckLocalWrite($states, $journal, $db, static fn (): bool => true), $database];
    }
}
