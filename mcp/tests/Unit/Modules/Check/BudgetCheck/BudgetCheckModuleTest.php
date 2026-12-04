<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\BudgetCheckModule;
use OCA\Mcp\Modules\Check\BudgetCheck\BudgetCheckToolCatalog;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateMonthlyTarget;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTargets;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTransactions;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateTransaction;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class BudgetCheckModuleTest extends TestCase {
    use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

    public function testManagerCreatesOneNewMonthlyTargetOnlyAfterConfirmationAndReplay(): void {
        [$module, $native, $lockCalls] = $this->fixture();
        $tool = 'budgetcheck_create_monthly_target';
        $arguments = ['workspaceId' => 4, 'categoryId' => 9, 'yearMonth' => '2026-12', 'plannedMinor' => 12345];
        $plan = $module->preview($tool, $arguments, 'alice');

        $transactionPlan = $module->preview('budgetcheck_create_transaction', [
            'workspaceId' => 4, 'categoryId' => 9, 'direction' => 'expense', 'bookingDate' => '2026-12-03',
            'amountMinor' => 100, 'title' => 'Parts',
        ], 'alice');
        $updatePlan = $module->preview('budgetcheck_update_transaction', [
            'workspaceId' => 4, 'transactionId' => 55, 'version' => 1, 'title' => 'Updated parts',
        ], 'alice');
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            $tool => $plan,
            'budgetcheck_create_transaction' => $transactionPlan,
            'budgetcheck_update_transaction' => $updatePlan,
        ]);
        self::assertSame(0, $native->budgets->upserts);
        self::assertSame('Example household', $plan['target']['workspaceName']);
        self::assertSame('Household bills', $plan['target']['categoryName']);
        self::assertSame(['minor' => 12345, 'currency' => 'EUR', 'decimal' => '123.45', 'decimals' => 2], $plan['after']['planned']);

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        $replay = $module->call($tool, $confirmed, 'alice')['structuredContent'];

        self::assertSame(1, $native->budgets->upserts);
        self::assertSame([['categoryId' => 9, 'plannedMinor' => 12345]], $native->budgets->rows);
        self::assertSame([4, 'alice', '2026-12'], $native->budgets->monthCall);
        self::assertSame(1, $lockCalls->count);
        self::assertTrue($lockCalls->inTransaction);
        self::assertSame(['workspace_id' => 4, 'category_id' => 9, 'budget_id' => 31], $result['operation']['resource_refs']);
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(1, $native->budgets->upserts);
    }

    public function testExistingTargetIsRejectedWithoutCallingNativeUpsert(): void {
        [$module, $native] = $this->fixture(existingTarget: true);

        try {
            $module->preview('budgetcheck_create_monthly_target', [
                'workspaceId' => 4,
                'categoryId' => 9,
                'yearMonth' => '2026-12',
                'plannedMinor' => 12345,
            ], 'alice');
            self::fail('Existing targets must not be changed by this tool.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::CONFLICT, $failure->getMessage());
        }

        self::assertSame(0, $native->budgets->upserts);
    }

    public function testInactiveCategoryIsRejected(): void {
        [$module, $native] = $this->fixture();
        $native->category['isActive'] = false;

        $this->expectException(\InvalidArgumentException::class);
        $module->preview('budgetcheck_create_monthly_target', [
            'workspaceId' => 4,
            'categoryId' => 9,
            'yearMonth' => '2026-12',
            'plannedMinor' => 12345,
        ], 'alice');
    }

    public function testClosedMonthIsRejectedBeforeTargetIsCreated(): void {
        [$module, $native] = $this->fixture(closedMonth: true);

        try {
            $module->preview('budgetcheck_create_monthly_target', [
                'workspaceId' => 4,
                'categoryId' => 9,
                'yearMonth' => '2026-12',
                'plannedMinor' => 12345,
            ], 'alice');
            self::fail('Closed months cannot accept new targets.');
        } catch (ToolFailure $failure) {
            self::assertSame(ToolFailure::CONFLICT, $failure->getMessage());
        }

        self::assertSame(0, $native->budgets->upserts);
    }

    public function testAmountCannotExceedNativeMoneyLimit(): void {
        [$module, $native] = $this->fixture();

        $this->expectException(\InvalidArgumentException::class);
        $module->preview('budgetcheck_create_monthly_target', [
            'workspaceId' => 4,
            'categoryId' => 9,
            'yearMonth' => '2026-12',
            'plannedMinor' => 10000000000000,
        ], 'alice');

        self::assertSame(0, $native->budgets->upserts);
    }

    public function testToolIsAppQualifiedAndHasNoDefaultGrant(): void {
        [$module] = $this->fixture();
        $definitions = $module->definitions();
        $write = array_values(array_filter($definitions, static fn (array $definition): bool => $definition['name'] === 'budgetcheck_create_monthly_target'))[0];

        self::assertSame('budgetcheck', $write['module']);
        self::assertSame('budgetcheck', $write['app']);
        self::assertFalse(GrantPolicy::defaultGranted('budgetcheck', 'create'));
        $published = \OCA\Mcp\Mcp\Confirmation\WriteGate::publish($write);
        self::assertArrayHasKey('confirm', $published['inputSchema']['properties']);
        self::assertArrayNotHasKey('amount', $write['inputSchema']['properties']);
    }

    public function testCreatesOneNativeTransactionAfterConfirmationAndReplay(): void {
        [$module, $native] = $this->fixture();
        $arguments = [
            'workspaceId' => 4, 'categoryId' => 9, 'direction' => 'expense', 'bookingDate' => '2026-12-03',
            'amountMinor' => 12500, 'title' => 'Repair parts', 'notes' => 'Pump service',
        ];
        $plan = $module->call('budgetcheck_create_transaction', $arguments, 'alice')['structuredContent'];
        self::assertSame(12500, $plan['after']['amountMinor']);
        self::assertSame([], $native->transactionCreates);
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $module->call('budgetcheck_create_transaction', $confirmed, 'alice')['structuredContent'];
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(['workspace_id' => 4, 'transaction_id' => 55], $result['operation']['resource_refs']);
        self::assertCount(1, $native->transactionCreates);
        self::assertSame(12500, $native->transactionCreates[0][2]['amountMinor']);
        self::assertTrue($module->call('budgetcheck_create_transaction', $confirmed, 'alice')['structuredContent']['operation']['replayed']);
        self::assertCount(1, $native->transactionCreates);
    }

    public function testTransactionCorrectionUsesTheLoadedVersionAndReceipt(): void {
        [$module, $native] = $this->fixture();
        $args = ['workspaceId' => 4, 'transactionId' => 55, 'version' => 1, 'amountMinor' => 15500];
        $plan = $module->preview('budgetcheck_update_transaction', $args, 'alice');
        self::assertSame(10000, $plan['before']['amountMinor']);
        self::assertSame(15500, $plan['after']['amountMinor']);
        $result = $module->call('budgetcheck_update_transaction', $args + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(['workspace_id' => 4, 'transaction_id' => 55], $result['operation']['resource_refs']);
        self::assertSame(15500, $native->transactionUpdates[0][2]['amountMinor']);
    }

    /** @return array{BudgetCheckModule, BudgetCheckTestServices, BudgetCheckTestLock} */
    private function fixture(bool $existingTarget = false, bool $closedMonth = false): array {
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);

        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(BudgetCheckNativeServices::VERSION);

        $lock = new BudgetCheckTestLock();
        $nativeServices = new BudgetCheckTestServices($existingTarget, $closedMonth);
        $native = new BudgetCheckNativeServices($nativeServices->resolve(...));
        $access = new BudgetCheckAccess($apps, $users, $native);
        $targets = new BudgetCheckTargets($access, $native, $db, $lock->acquire(...));

        $factories = [];
        foreach (BudgetCheckToolCatalog::classes() as $toolClass) {
            $factories[$toolClass::definition()->name] = match ($toolClass) {
                CreateMonthlyTarget::class => fn () => new CreateMonthlyTarget($writes, $targets),
                CreateTransaction::class => fn () => new CreateTransaction($writes, new BudgetCheckTransactions($access, $native)),
                UpdateTransaction::class => fn () => new UpdateTransaction($writes, new BudgetCheckTransactions($access, $native)),
                default => static fn () => throw new \LogicException('Read factory unused in this test.'),
            };
        }

        return [new BudgetCheckModule($factories, $access), $nativeServices, $lock];
    }
}

final class BudgetCheckTestLock {
    public int $count = 0;
    public bool $inTransaction = false;
    public function acquire(IDBConnection $db, int $workspaceId): void {
        $this->count++;
        $this->inTransaction = $db->inTransaction();
    }
}

final class BudgetCheckTestServices {
    public array $workspace = [
        'id' => 4, 'name' => 'Example household', 'type' => 'household', 'role' => 'manager',
        'currencyCode' => 'EUR', 'currencyDecimals' => 2, 'isActive' => true, 'isClosed' => false,
    ];
    public array $category = [
        'id' => 9, 'workspaceId' => 4, 'name' => 'Household bills', 'type' => 'expense',
        'groupKey' => null, 'isActive' => true,
    ];
    public object $budgets;
    public array $transactionCreates = [];
    public array $transactionUpdates = [];
    private object $snapshots;
    private object $access;
    public bool $existingTarget;

    public function __construct(bool $existingTarget, bool $closedMonth) {
        $this->existingTarget = $existingTarget;
        $this->snapshots = new class($closedMonth) {
            public function __construct(private bool $closed) {}
            public function isMonthClosed(int $workspaceId, string $month): bool { return $this->closed; }
        };
        $this->access = new class {
            public function canUseApp(string $uid): bool { return $uid === 'alice'; }
        };
        $this->budgets = new class($this) {
            public int $upserts = 0;
            public array $rows = [];
            public array $monthCall = [];
            public function __construct(private BudgetCheckTestServices $owner) {}
            public function listForMonth(int $workspaceId, string $uid, string $month, string $currency): array {
                $this->monthCall = [$workspaceId, $uid, $month];
                return $this->owner->existingTarget ? [[
                    'id' => 31, 'workspaceId' => 4, 'yearMonth' => '2026-12', 'categoryId' => 9,
                    'planned' => ['minor' => 500, 'currency' => 'EUR', 'decimal' => '5.00', 'decimals' => 2],
                ]] : ($this->upserts > 0 ? [[
                    'id' => 31, 'workspaceId' => 4, 'yearMonth' => '2026-12', 'categoryId' => 9,
                    'planned' => ['minor' => 12345, 'currency' => 'EUR', 'decimal' => '123.45', 'decimals' => 2],
                ]] : []);
            }
            public function bulkUpsert(int $workspaceId, string $uid, string $month, array $rows, array $workspace): array {
                $this->upserts++;
                $this->rows = $rows;
                return $this->listForMonth($workspaceId, $uid, $month, $workspace['currencyCode']);
            }
        };
    }

    public function resolve(string $class): object {
        return match ($class) {
            'OCA\\BudgetCheck\\Service\\AccessControlService' => $this->access,
            'OCA\\BudgetCheck\\Service\\WorkspaceService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function getForUser(int $id, string $uid): array {
                    if ($uid !== 'alice' || $id !== 4) {
                        throw new \RuntimeException('Access denied');
                    }
                    return $this->owner->workspace;
                }
            },
            'OCA\\BudgetCheck\\Service\\CategoryService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function loadForWorkspace(int $categoryId, int $workspaceId): ?array {
                    return $categoryId === 9 && $workspaceId === 4 ? $this->owner->category : null;
                }
            },
            'OCA\\BudgetCheck\\Service\\BudgetService' => $this->budgets,
            'OCA\\BudgetCheck\\Service\\CategoryService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function loadForWorkspace(int $categoryId, int $workspaceId): ?array {
                    return $categoryId === 9 && $workspaceId === 4 ? $this->owner->category : null;
                }
            },
            'OCA\\BudgetCheck\\Service\\TransactionService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function validateCreatePayload(int $workspaceId, string $uid, array $payload, array $workspace, array $category, ?array $bookingStatus = null): void {}
                public function create(int $workspaceId, string $uid, array $payload, array $workspace, array $category, ?array $bookingStatus = null): array {
                    $this->owner->transactionCreates[] = [$workspaceId, $uid, $payload];
                    return ['id' => 55, 'version' => 1, 'direction' => $payload['direction'], 'bookingDate' => $payload['bookingDate'], 'amount' => ['minor' => $payload['amountMinor']]];
                }
                public function loadForWorkspace(int $transactionId, int $workspaceId): ?array {
                    return $transactionId === 55 && $workspaceId === 4 ? [
                        'id' => 55, 'workspace_id' => 4, 'version' => 1, 'direction' => 'expense',
                        'booking_date' => '2026-12-01', 'amount_minor' => 10000, 'title' => 'Parts', 'notes' => null,
                        'deleted_at' => null, 'category_id' => 9,
                    ] : null;
                }
                public function update(int $transactionId, string $uid, array $payload, array $workspace, ?array $category = null, ?array $bookingStatus = null): array {
                    $this->owner->transactionUpdates[] = [$transactionId, $uid, $payload];
                    return ['id' => $transactionId, 'version' => 2, 'direction' => 'expense', 'bookingDate' => '2026-12-01', 'amount' => ['minor' => $payload['amountMinor'] ?? 10000]];
                }
            },
            'OCA\\BudgetCheck\\Service\\SnapshotService' => $this->snapshots,
            default => throw new \LogicException('Unexpected BudgetCheck service: ' . $class),
        };
    }
}
