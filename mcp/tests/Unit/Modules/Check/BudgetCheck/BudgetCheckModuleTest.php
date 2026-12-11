<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckOnboarding;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckWorkspaceSettings;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\WorkspaceRecord;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListCategories;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadBudgetTargets;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ManageBudgetTargets;
use OCA\Mcp\Modules\Check\BudgetCheck\Budgets\BudgetCheckTargetManagement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateCategory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\DeactivateCategory;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckCategories;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTransactions;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateCategory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AddWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AddWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckMembers;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckRecurringRules;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateRecurringExpense;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateRecurringExpense;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateRecurringIncome;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateRecurringIncome;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\PreviewRecurringOccurrences;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\MaterializeRecurringOccurrences;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\DeleteTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\PromotePlannedTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTransactionReceipts;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveTransactionReceipt;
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
use OCA\Mcp\Migration\Version003000Date20261208000000;
use OCA\Mcp\Migration\Version003000Date20261208001000;
use OCA\Mcp\Migration\Version003000Date20261208002000;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptFiles;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AttachTransactionReceipt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReverseInternalSettlement;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IURLGenerator;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckDebtAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtOperations;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtStore;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CancelInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalSettlement;
use PHPUnit\Framework\TestCase;

final class BudgetCheckModuleTest extends TestCase {
    use \OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;

    public function testExpenseCheck104DoesNotEnableReimbursementLinks(): void {
        $resolved = [];
        $native = new BudgetCheckNativeServices(static function (string $service) use (&$resolved): object {
            $resolved[] = $service;
            return new class {
                public function supportsExpenseReimbursementLinks(): bool {
                    return true;
                }
            };
        });

        self::assertSame('native_extension_required', $native->reimbursementLinkStatus('1.0.4'));
        self::assertSame([], $resolved);
        self::assertSame('available', $native->reimbursementLinkStatus('1.0.3.2'));
    }

    public function testReceiptAttachmentIsDiscoverableAndRequiresFilesRead(): void {
        $tools = BudgetCheckToolCatalog::definitions();
        self::assertArrayHasKey('budgetcheck_attach_transaction_receipt', $tools);
        $tool = $tools['budgetcheck_attach_transaction_receipt'];
        self::assertSame('edit', $tool['operation']);
        self::assertSame(['files' => ['read']], $tool['grantAllOf']);
        self::assertSame(['workspaceId', 'transactionId', 'fileId'], $tool['inputSchema']['required']);
    }

    public function testReceiptLinkRequiresConfirmationAndReplaysWithoutDuplication(): void {
        [$module] = $this->fixture();
        $tool = 'budgetcheck_attach_transaction_receipt';
        $arguments = ['workspaceId' => 4, 'transactionId' => 55, 'fileId' => 120];
        $plan = $module->preview($tool, $arguments, 'alice');
        self::assertSame('receipt.pdf', $plan['after']['receipt']['name']);
        // Another preview before confirmation still sees the same linkable file.
        self::assertSame($plan['plan_state'], $module->preview($tool, $arguments, 'alice')['plan_state']);
        $confirmed = $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(120, $result['receipt']['fileId']);
        self::assertSame(80, $result['receipt']['id']);
        self::assertSame(80, $result['operation']['resource_refs']['receipt_id']);
        self::assertSame(120, $result['operation']['resource_refs']['receipt_file_id']);
        self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
        $this->expectException(ToolFailure::class);
        $module->preview($tool, $arguments, 'alice');
    }

    public function testReceiptWriteRequiresNativeReferenceCapability(): void {
        [$module, $native] = $this->fixture();
        $native->fileReferenceCapability = false;
        $tool = 'budgetcheck_attach_transaction_receipt';
        self::assertNotContains($tool, array_column($module->definitions(), 'name'));
        $this->expectException(\OCA\Mcp\Mcp\Tools\Validation\UnknownToolException::class);
        $module->preview($tool, ['workspaceId' => 4, 'transactionId' => 55, 'fileId' => 120], 'alice');
    }

    public function testDebtToolsRequireNativeDebtCapability(): void {
        [$module, $native] = $this->fixture();
        $native->debtCapability = false;
        $names = array_column($module->definitions(), 'name');
        self::assertNotContains('budgetcheck_list_internal_debts', $names);
        self::assertNotContains('budgetcheck_record_internal_settlement', $names);
        self::assertContains('budgetcheck_list_transactions', $names);
        $this->expectException(\OCA\Mcp\Mcp\Tools\Validation\UnknownToolException::class);
        $module->call('budgetcheck_read_internal_debt', ['workspaceId' => 4, 'debtId' => 1], 'alice');
    }

    public function testTransactionListReturnsNativeAttachmentsWithoutExposingInternalMetadata(): void {
        [$module, $native] = $this->fixture();
        $native->attachments = [[
            'id' => 80, 'transactionId' => 55, 'fileName' => 'uploaded-in-budgetcheck.pdf',
            'mimeType' => 'application/pdf', 'fileSize' => 900,
            'createdBy' => 'alice', 'createdAt' => '2026-12-01T10:00:00+00:00',
            'downloadUrl' => '/index.php/apps/budgetcheck/attachments/80/download',
            'storedName' => 'internal.pdf',
        ]];
        $arguments = ['workspaceId' => 4, 'from' => '2026-12-01', 'to' => '2026-12-02'];
        $list = $module->call('budgetcheck_list_transactions', $arguments + ['includeReceipts' => true], 'alice');
        $receipt = $list['structuredContent']['transactions'][0]['receipts'][0];
        self::assertSame(80, $receipt['id']);
        self::assertSame('uploaded-in-budgetcheck.pdf', $receipt['name']);
        self::assertArrayNotHasKey('storedName', $receipt);
        $list = $module->call('budgetcheck_list_transactions', $arguments, 'alice');
        self::assertArrayNotHasKey('receipts', $list['structuredContent']['transactions'][0]);
    }

    public function testWorkspaceAndCategorySetupToolsAreDiscoverable(): void {
        $names = array_map(
            static fn (string $class): string => $class::definition()->name,
            BudgetCheckToolCatalog::classes(),
        );

        self::assertContains('budgetcheck_create_workspace', $names);
        self::assertContains('budgetcheck_list_categories', $names);
        self::assertContains('budgetcheck_create_category', $names);
    }

    public function testWorkspaceAndCategoryPreviewEnforceNativeCreationAndManagerRules(): void {
        [, $native] = $this->fixture();
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(BudgetCheckNativeServices::VERSION);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);
        $access = new BudgetCheckAccess($apps, $users, new BudgetCheckNativeServices($native->resolve(...)));
        $onboarding = new BudgetCheckOnboarding($access, new BudgetCheckNativeServices($native->resolve(...)));

        $workspace = $onboarding->workspaceSnapshot(['name' => 'Operations', 'type' => 'household'], 'alice', false);
        self::assertSame([
            'name' => 'Operations', 'type' => 'household', 'currencyCode' => 'EUR',
            'timezone' => 'Europe/Madrid', 'privacyMode' => 'standard',
        ], $workspace['after']);
        $category = $onboarding->categorySnapshot([
            'workspaceId' => 4, 'name' => 'Supplies', 'type' => 'expense',
        ], 'alice', false);
        self::assertSame(4, $category['target']['workspaceId']);
        self::assertSame(['workspaceId' => 4, 'name' => 'Supplies', 'type' => 'expense'], $category['after']);
    }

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
        $workspacePlan = $module->preview('budgetcheck_create_workspace', [
            'name' => 'Operations', 'type' => 'household',
        ], 'alice');
        $categoryPlan = $module->preview('budgetcheck_create_category', [
            'workspaceId' => 4, 'name' => 'Supplies', 'type' => 'expense',
        ], 'alice');
        $memberPlan = $module->preview('budgetcheck_add_workspace_member', [
            'workspaceId' => 4, 'userId' => 'bob', 'role' => 'viewer',
        ], 'alice');
        $memberUpdatePlan = $module->preview('budgetcheck_update_workspace_member', [
            'workspaceId' => 4, 'memberId' => 44, 'role' => 'contributor',
        ], 'alice');
        $memberRemovePlan = $module->preview('budgetcheck_remove_workspace_member', [
            'workspaceId' => 4, 'memberId' => 44,
        ], 'alice');
        $groupPlan = $module->preview('budgetcheck_add_workspace_group', [
            'workspaceId' => 4, 'groupId' => 'finance', 'role' => 'viewer',
        ], 'alice');
        $groupUpdatePlan = $module->preview('budgetcheck_update_workspace_group', [
            'workspaceId' => 4, 'memberId' => 74, 'role' => 'contributor',
        ], 'alice');
        $groupRemovePlan = $module->preview('budgetcheck_remove_workspace_group', [
            'workspaceId' => 4, 'memberId' => 74,
        ], 'alice');
        $recurringCreatePlan = $module->preview('budgetcheck_create_recurring_expense', [
            'workspaceId' => 4, 'categoryId' => 9, 'title' => 'Office supplies',
            'amountMinor' => 2500, 'frequency' => 'monthly', 'startDate' => '2026-12-01',
        ], 'alice');
        $recurringUpdatePlan = $module->preview('budgetcheck_update_recurring_expense', [
            'workspaceId' => 4, 'ruleId' => 88, 'isActive' => false,
        ], 'alice');
        $native->category['type'] = $native->ruleDirection = 'income';
        $incomePlan = $module->preview('budgetcheck_create_recurring_income', [
            'workspaceId' => 4, 'categoryId' => 9, 'title' => 'Office fee',
            'amountMinor' => 2500, 'frequency' => 'monthly', 'startDate' => '2026-12-01',
        ], 'alice');
        $incomeUpdatePlan = $module->preview('budgetcheck_update_recurring_income', [
            'workspaceId' => 4, 'ruleId' => 88, 'isActive' => false,
        ], 'alice');
        $materializePlan = $module->preview('budgetcheck_materialize_recurring_occurrences', [
            'workspaceId' => 4, 'ruleId' => 88, 'through' => '2026-12-31',
        ], 'alice');
        $native->category['type'] = $native->ruleDirection = 'expense';
        $native->attachments = [['id' => 77, 'sourceFileId' => 120]];
        $unlinkPlan = $module->preview('budgetcheck_remove_transaction_receipt', [
            'workspaceId' => 4, 'transactionId' => 55, 'receiptId' => 77,
        ], 'alice');
        $deletePlan = $module->preview('budgetcheck_delete_transaction', [
            'workspaceId' => 4, 'transactionId' => 55, 'version' => 1,
        ], 'alice');
        $native->attachments = [];
        $createDebt = ['workspaceId' => 4, 'title' => 'Advance', 'creditorId' => 'alice', 'debtorId' => 'bob',
            'amountMinor' => 12005, 'incurredOn' => '2026-12-01'];
        $createDebtPlan = $module->preview('budgetcheck_record_internal_debt', $createDebt, 'alice');
        $debt = $module->call('budgetcheck_record_internal_debt', $createDebt + [
            'confirm' => true, 'plan_state' => $createDebtPlan['plan_state'], 'operation_id' => $createDebtPlan['operation_id'],
        ], 'alice')['structuredContent']['debt'];
        $debtArgs = ['workspaceId' => 4, 'debtId' => $debt['id']];
        $recordPaymentPlan = $module->preview('budgetcheck_record_internal_settlement', $debtArgs + [
            'paidOn' => '2026-12-02', 'amountMinor' => 702,
        ], 'alice');
        $compensationPlan = $module->preview('budgetcheck_record_internal_settlement', $debtArgs + [
            'paidOn' => '2026-12-02', 'amountMinor' => 702, 'settlementType' => 'expense_compensation',
            'concept' => 'Advance for parts',
        ], 'alice');
        $compensationText = $module->renderPlan('budgetcheck_record_internal_settlement', $compensationPlan);
        self::assertStringContainsString('expense compensation', $compensationText);
        self::assertStringContainsString('Advance for parts', $compensationText);
        $cancelDebtPlan = $module->preview('budgetcheck_cancel_internal_debt', $debtArgs + [
            'reason' => 'Duplicate recording',
        ], 'alice');
        $payment = $module->call('budgetcheck_record_internal_settlement', $debtArgs + [
            'paidOn' => '2026-12-02', 'amountMinor' => 702,
            'confirm' => true, 'plan_state' => $recordPaymentPlan['plan_state'], 'operation_id' => $recordPaymentPlan['operation_id'],
        ], 'alice')['structuredContent']['settlement'];
        $reversePlan = $module->preview('budgetcheck_reverse_internal_settlement', $debtArgs + [
            'settlementId' => $payment['id'], 'reason' => 'Wrong payment',
        ], 'alice');
        $receiptPlan = $module->preview('budgetcheck_attach_transaction_receipt', [
            'workspaceId' => 4, 'transactionId' => 55, 'fileId' => 120,
        ], 'alice');
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            $tool => $plan,
            'budgetcheck_manage_targets' => $module->preview('budgetcheck_manage_targets', [
                'workspaceId' => 4, 'yearMonth' => '2026-12', 'copyDefaults' => true,
            ], 'alice'),
            'budgetcheck_create_transaction' => $transactionPlan,
            'budgetcheck_update_transaction' => $updatePlan,
            'budgetcheck_create_workspace' => $workspacePlan,
            'budgetcheck_create_category' => $categoryPlan,
            'budgetcheck_create_counterparty' => $module->preview('budgetcheck_create_counterparty', [
                'workspaceId' => 4, 'name' => 'Office supplier',
            ], 'alice'),
            'budgetcheck_update_workspace' => $module->preview('budgetcheck_update_workspace', [
                'workspaceId' => 4, 'name' => 'Updated workspace',
            ], 'alice'),
            'budgetcheck_update_category' => $module->preview('budgetcheck_update_category', [
                'workspaceId' => 4, 'categoryId' => 9, 'name' => 'Updated category',
            ], 'alice'),
            'budgetcheck_deactivate_category' => $module->preview('budgetcheck_deactivate_category', [
                'workspaceId' => 4, 'categoryId' => 9,
            ], 'alice'),
            'budgetcheck_add_workspace_member' => $memberPlan,
            'budgetcheck_update_workspace_member' => $memberUpdatePlan,
            'budgetcheck_remove_workspace_member' => $memberRemovePlan,
            'budgetcheck_add_workspace_group' => $groupPlan,
            'budgetcheck_update_workspace_group' => $groupUpdatePlan,
            'budgetcheck_remove_workspace_group' => $groupRemovePlan,
            'budgetcheck_create_recurring_expense' => $recurringCreatePlan,
            'budgetcheck_update_recurring_expense' => $recurringUpdatePlan,
            'budgetcheck_create_recurring_income' => $incomePlan,
            'budgetcheck_update_recurring_income' => $incomeUpdatePlan,
            'budgetcheck_materialize_recurring_occurrences' => $materializePlan,
            'budgetcheck_remove_transaction_receipt' => $unlinkPlan,
            'budgetcheck_delete_transaction' => $deletePlan,
            'budgetcheck_promote_planned_transaction' => $module->preview('budgetcheck_promote_planned_transaction', [
                'workspaceId' => 4, 'transactionId' => 55, 'version' => 1,
            ], 'alice'),
            'budgetcheck_record_internal_debt' => $createDebtPlan,
            'budgetcheck_record_internal_settlement' => $compensationPlan,
            'budgetcheck_cancel_internal_debt' => $cancelDebtPlan,
            'budgetcheck_reverse_internal_settlement' => $reversePlan,
            'budgetcheck_attach_transaction_receipt' => $receiptPlan,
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
    public function testWorkspaceSettingsRoundTripAndRejectStaleConfirmation(): void {
        [$module, $native, $lock] = $this->fixture();
        $tool = 'budgetcheck_update_workspace';
        $scope = ['workspaceId' => 4];
        $args = $scope + ['name' => 'Updated household', 'timezone' => 'Europe/Paris'];
        $read = static fn (): array => $module->call('budgetcheck_read_workspace', $scope, 'alice')['structuredContent']['workspace'];
        self::assertSame('Example household', $read()['name']);
        self::assertSame(['read', 'update'], $read()['allowedActions']);

        $plan = $module->preview($tool, $args, 'alice');
        self::assertSame('Example household', $native->workspace['name']);
        $native->workspace['name'] = 'Native edit while confirming';
        try {
            $module->call($tool, $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']], 'alice');
            self::fail('A stale confirmation overwrote a workspace edit.');
        } catch (\OCA\Mcp\Mcp\Confirmation\PlanChanged) {
            self::assertSame('Native edit while confirming', $native->workspace['name']);
        }

        $plan = $module->preview($tool, $args, 'alice');
        $confirmed = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $updated = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame('Updated household', $updated['workspace']['name']);
        self::assertSame('Europe/Paris', $read()['timezone']);
        self::assertTrue($module->call($tool, $confirmed, 'alice')['structuredContent']['operation']['replayed']);
        self::assertSame(2, $lock->count);
    }

    public function testCategoryUpdatesAndDeactivationKeepTheNativeIdentity(): void {
        [$module, $native] = $this->fixture();
        $target = ['workspaceId' => 4, 'categoryId' => 9];
        $write = static function (string $tool, array $args) use ($module, $target): array {
            $args += $target;
            $plan = $module->preview($tool, $args, 'alice');
            return $module->call($tool, $args + [
                'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
            ], 'alice')['structuredContent']['category'];
        };
        $updated = $write('budgetcheck_update_category', ['name' => 'Office bills']);
        self::assertSame(9, $updated['id']);
        self::assertSame('Office bills', $updated['name']);
        self::assertSame('expense', $updated['type']);

        $archived = $write('budgetcheck_deactivate_category', []);
        self::assertSame($updated['id'], $archived['id']);
        self::assertFalse($archived['isActive']);
        self::assertSame($native->category['name'], $archived['name']);
        $visible = $module->call('budgetcheck_list_categories', ['workspaceId' => 4], 'alice')['structuredContent']['categories'];
        self::assertSame([], $visible);
        $history = $module->call('budgetcheck_list_categories', ['workspaceId' => 4, 'includeInactive' => true], 'alice')['structuredContent']['categories'];
        self::assertSame(9, $history[0]['id']);
    }

    public function testBudgetTargetPlansCompareNativeRowsAndRespectClosedMonths(): void {
        [$module] = $this->fixture(existingTarget: true);
        $args = ['workspaceId' => 4, 'yearMonth' => '2026-12', 'copyDefaults' => true];
        $ignored = $module->preview('budgetcheck_manage_targets', $args, 'alice');
        self::assertSame([], $ignored['changes']);
        $copy = $module->preview('budgetcheck_manage_targets', $args + ['replaceExisting' => true], 'alice');
        self::assertSame(500, $copy['changes'][0]['beforeMinor']);
        self::assertSame(1000, $copy['changes'][0]['afterMinor']);
        self::assertSame(31, $copy['changes'][0]['nativeId']);
        $remove = $module->preview('budgetcheck_manage_targets', array_diff_key($args, ['copyDefaults' => true]) + [
            'targets' => [['categoryId' => 9, 'plannedMinor' => 0]],
        ], 'alice');
        self::assertSame(0, $remove['changes'][0]['afterMinor']);

        [$closed] = $this->fixture(closedMonth: true);
        $this->expectExceptionMessage(ToolFailure::CONFLICT);
        $closed->preview('budgetcheck_manage_targets', $args, 'alice');
    }

    private function fixture(bool $existingTarget = false, bool $closedMonth = false): array {
        $db = (new SqliteDatabase($this, [
            new Version002700Date20261107000000(),
            new Version003000Date20261208000000(),
            new Version003000Date20261208001000(),
            new Version003000Date20261208002000(),
        ]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);

        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturnCallback(function (string $uid): IUser {
            $user = $this->createStub(IUser::class);
            $user->method('isEnabled')->willReturn(true);
            $user->method('getUID')->willReturn($uid);
            return $user;
        });
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(BudgetCheckNativeServices::VERSION);

        $lock = new BudgetCheckTestLock();
        $nativeServices = new BudgetCheckTestServices($existingTarget, $closedMonth);
        $native = new BudgetCheckNativeServices($nativeServices->resolve(...));
        $access = new BudgetCheckAccess($apps, $users, $native);
        $targets = new BudgetCheckTargets($access, $native, $db, $lock->acquire(...));
        $onboarding = new BudgetCheckOnboarding($access, $native);
        $members = new BudgetCheckMembers($access, $native);
        $recurring = new BudgetCheckRecurringRules($access, $native, $db);
        $debtOperations = new InternalDebtOperations(
            new BudgetCheckDebtAccess($access, $native), new InternalDebtStore($db, $clock), $db, static function (): void {},
        );

        $source = $this->createStub(File::class);
        $source->method('getId')->willReturn(120);
        $source->method('getName')->willReturn('receipt.pdf');
        $source->method('getPath')->willReturn('/alice/files/receipt.pdf');
        $source->method('getEtag')->willReturn('receipt-etag');
        $source->method('isReadable')->willReturn(true);
        $folder = $this->createStub(Folder::class);
        $folder->method('getById')->willReturnCallback(static fn (int $id): array => $id === 120 ? [$source] : []);
        $folder->method('getRelativePath')->willReturn('/receipt.pdf');
        $root = $this->createStub(IRootFolder::class);
        $root->method('getUserFolder')->willReturn($folder);
        $guard = $this->createStub(FilesAccessGuard::class);
        $guard->method('isVisible')->willReturn(true);
        $urls = $this->createStub(IURLGenerator::class);
        $urls->method('linkToRouteAbsolute')->willReturn('https://nextcloud.example/f/120');
        $receipts = new BudgetCheckReceiptLinks(
            $access, $native, new BudgetCheckReceiptFiles($root, $guard, $urls),
            $db, static function (): void {},
        );

        $workspaceRecord = new WorkspaceRecord($urls);
        $targetManagement = new BudgetCheckTargetManagement($access, $native, $db, $lock->acquire(...));
        $categories = new BudgetCheckCategories($access, $native, $db, $lock->acquire(...));
        $workspaceSettings = new BudgetCheckWorkspaceSettings($access, $native, $workspaceRecord, $db, $lock->acquire(...));
        $factories = [];
        foreach (BudgetCheckToolCatalog::classes() as $toolClass) {
            $factories[$toolClass::definition()->name] = match ($toolClass) {
                CreateMonthlyTarget::class => fn () => new CreateMonthlyTarget($writes, $targets),
                ReadBudgetTargets::class => fn () => new ReadBudgetTargets($targetManagement),
                ManageBudgetTargets::class => fn () => new ManageBudgetTargets($writes, $targetManagement),
                CreateTransaction::class => fn () => new CreateTransaction($writes, new BudgetCheckTransactions($access, $native, $db)),
                UpdateTransaction::class => fn () => new UpdateTransaction($writes, new BudgetCheckTransactions($access, $native, $db)),
                CreateWorkspace::class => fn () => new CreateWorkspace($writes, $onboarding),
                ReadWorkspace::class => fn () => new ReadWorkspace($access, $workspaceRecord),
                UpdateWorkspace::class => fn () => new UpdateWorkspace($writes, $workspaceSettings),
                CreateCategory::class => fn () => new CreateCategory($writes, $onboarding),
                ListCategories::class => fn () => new ListCategories(new BudgetCheckReader($access, $native)),
                UpdateCategory::class => fn () => new UpdateCategory($writes, $categories),
                DeactivateCategory::class => fn () => new DeactivateCategory($writes, $categories),
                AddWorkspaceMember::class => fn () => new AddWorkspaceMember($writes, $members),
                UpdateWorkspaceMember::class => fn () => new UpdateWorkspaceMember($writes, $members),
                RemoveWorkspaceMember::class => fn () => new RemoveWorkspaceMember($writes, $members),
                AddWorkspaceGroup::class => fn () => new AddWorkspaceGroup($writes, $members),
                UpdateWorkspaceGroup::class => fn () => new UpdateWorkspaceGroup($writes, $members),
                RemoveWorkspaceGroup::class => fn () => new RemoveWorkspaceGroup($writes, $members),
                CreateRecurringExpense::class => fn () => new CreateRecurringExpense($writes, $recurring),
                UpdateRecurringExpense::class => fn () => new UpdateRecurringExpense($writes, $recurring),
                CreateRecurringIncome::class => fn () => new CreateRecurringIncome($writes, $recurring),
                UpdateRecurringIncome::class => fn () => new UpdateRecurringIncome($writes, $recurring),
                PreviewRecurringOccurrences::class => fn () => new PreviewRecurringOccurrences($recurring),
                MaterializeRecurringOccurrences::class => fn () => new MaterializeRecurringOccurrences($writes, $recurring),
                ReadTransaction::class => fn () => new ReadTransaction(new BudgetCheckReader($access, $native)),
                DeleteTransaction::class => fn () => new DeleteTransaction($writes, new BudgetCheckTransactions($access, $native, $db)),
                PromotePlannedTransaction::class => fn () => new PromotePlannedTransaction($writes, new BudgetCheckTransactions($access, $native, $db)),
                ListTransactionReceipts::class => fn () => new ListTransactionReceipts($receipts, static fn (): bool => true),
                RemoveTransactionReceipt::class => fn () => new RemoveTransactionReceipt($writes, $receipts),
                RecordInternalDebt::class => fn () => new RecordInternalDebt($writes, $debtOperations),
                RecordInternalSettlement::class => fn () => new RecordInternalSettlement($writes, $debtOperations),
                CancelInternalDebt::class => fn () => new CancelInternalDebt($writes, $debtOperations),
                ReverseInternalSettlement::class => fn () => new ReverseInternalSettlement($writes, $debtOperations),
                \OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTransactions::class => fn () =>
                    new \OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTransactions(
                        new \OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader($access, $native),
                        $receipts,
                        static fn (): bool => true,
                    ),
                AttachTransactionReceipt::class => fn () => new AttachTransactionReceipt($writes, $receipts),
                \OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateBudgetCheckCounterparty::class => fn () =>
                    new \OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateBudgetCheckCounterparty(
                        $writes, new \OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckCounterparties($access, $native, $db),
                    ),
                default => static fn () => throw new \LogicException('Read factory unused in this test.'),
            };
        }

        return [new BudgetCheckModule(
            $factories, $access, null, $native->supportsFileReferences(...),
            static fn (): bool => $nativeServices->debtCapability,
        ), $nativeServices, $lock];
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
        'createdBy' => 'alice', 'createdAt' => '2026-11-30 10:00:00',
        'timezone' => 'Europe/Madrid', 'privacyMode' => 'standard', 'updatedAt' => '2026-12-01T10:00:00Z',
    ];
    public array $category = [
        'id' => 9, 'workspaceId' => 4, 'name' => 'Household bills', 'type' => 'expense',
        'groupKey' => null, 'isActive' => true,
    ];
    public object $budgets;
    public array $attachments = [];
    public bool $fileReferenceCapability = true;
    public bool $debtCapability = true;
    public string $ruleDirection = 'expense';
    public array $transactionCreates = [];
    public array $transactionUpdates = [];
    private object $snapshots;
    private object $access;
    private object $debts;
    public bool $existingTarget;

    public function __construct(bool $existingTarget, bool $closedMonth) {
        $this->existingTarget = $existingTarget;
        $this->debts = new BudgetCheckDebtPlanFixture();
        $this->snapshots = new class($closedMonth) {
            public function __construct(private bool $closed) {}
            public function isMonthClosed(int $workspaceId, string $month): bool { return $this->closed; }
        };
        $this->access = new class {
            public function canUseApp(string $uid): bool { return $uid === 'alice' || $uid === 'bob'; }
            public function role(int $workspaceId, string $uid): ?string {
                return $workspaceId === 4 && $this->canUseApp($uid) ? 'manager' : null;
            }
            public function canCreateAnyWorkspace(string $uid): bool { return $uid === 'alice'; }
            public function canCreateWorkspace(string $uid, string $privacyMode): bool { return $uid === 'alice' && $privacyMode === 'standard'; }
            public function getDefaultCurrency(): string { return 'EUR'; }
            public function getDefaultTimezone(): string { return 'Europe/Madrid'; }
            public function forgetPrivacyModeCache(int $workspaceId): void {}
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
            public function listDefaults(int $workspaceId, string $uid, string $currency): array {
                return [['id' => 32, 'workspaceId' => 4, 'categoryId' => 9, 'planned' => ['minor' => 1000, 'currency' => $currency]]];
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
                public function updateWorkspace(int $id, string $uid, array $payload): array {
                    $this->owner->workspace = $payload + $this->getForUser($id, $uid);
                    return $this->owner->workspace;
                }
                public function createWorkspace(string $uid, array $payload): array {
                    if ($uid !== 'alice') {
                        throw new \RuntimeException('Access denied');
                    }
                    return ['id' => 19, 'name' => $payload['name'], 'type' => $payload['type'], 'currencyCode' => 'EUR', 'role' => 'manager'];
                }
                public function listMembers(int $workspaceId, string $uid): array {
                    return [
                        ['id' => 44, 'type' => 'user', 'userId' => 'bob', 'role' => 'viewer'],
                        ['id' => 74, 'type' => 'group', 'groupId' => 'finance', 'role' => 'viewer'],
                    ];
                }
                public function addMember(int $workspaceId, string $uid, array $payload): array {
                    return [['id' => 44, 'type' => 'user', 'userId' => $payload['userId'], 'role' => $payload['role']]];
                }
                public function updateMember(int $memberId, string $uid, array $payload): array {
                    return [['id' => $memberId, 'type' => 'user', 'userId' => 'bob', 'role' => $payload['role']]];
                }
                public function removeMember(int $memberId, string $uid): array { return ['id' => $memberId]; }
                public function addGroupMember(int $workspaceId, string $uid, array $payload): array {
                    return [['id' => 74, 'type' => 'group', 'groupId' => $payload['groupId'], 'role' => $payload['role']]];
                }
                public function updateGroupMember(int $memberId, string $uid, array $payload): array {
                    return [['id' => $memberId, 'type' => 'group', 'groupId' => 'finance', 'role' => $payload['role']]];
                }
                public function removeGroupMember(int $memberId, string $uid): array { return []; }
            },
            'OCA\\BudgetCheck\\Service\\CategoryService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function loadForWorkspace(int $categoryId, int $workspaceId): ?array {
                    return $categoryId === 9 && $workspaceId === 4 ? $this->owner->category : null;
                }
                public function listForWorkspace(int $workspaceId, string $uid, bool $includeInactive = false): array {
                    return $includeInactive || $this->owner->category['isActive'] ? [$this->owner->category] : [];
                }
                public function update(int $categoryId, string $uid, array $payload): array {
                    $this->owner->category = $payload + $this->owner->category;
                    return $this->owner->category;
                }
                public function deactivate(int $categoryId, string $uid): array {
                    return $this->update($categoryId, $uid, ['isActive' => false]);
                }
            },
            'OCA\\BudgetCheck\\Service\\BudgetService' => $this->budgets,
            'OCA\\BudgetCheck\\Service\\InternalDebtService' => $this->debts,
            'OCA\\BudgetCheck\\Service\\RecurringRuleService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function ownerWorkspaceId(int $ruleId): ?int { return $ruleId === 88 ? 4 : null; }
                public function loadHydrated(int $ruleId, string $currencyCode): array {
                    return ['id' => 88, 'workspaceId' => 4, 'categoryId' => 9, 'direction' => $this->owner->ruleDirection,
                        'title' => 'Office supplies', 'amount' => ['minor' => 2500], 'frequency' => 'monthly',
                        'nextDueDate' => '2026-12-01', 'isActive' => true, 'postingMode' => 'plan'];
                }
                public function preview(int $ruleId, string $uid, ?string $through, array $workspace): array {
                    return ['rule' => $this->loadHydrated($ruleId, $workspace['currencyCode']), 'occurrences' => [
                        ['date' => '2026-12-01', 'amount' => ['minor' => 2500, 'currency' => $workspace['currencyCode']]],
                    ]];
                }
            },
            'OCA\\BudgetCheck\\Service\\CategoryService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function loadForWorkspace(int $categoryId, int $workspaceId): ?array {
                    return $categoryId === 9 && $workspaceId === 4 ? $this->owner->category : null;
                }
            },
            'OCA\\BudgetCheck\\Service\\TransactionAttachmentService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function supportsFileReferences(): bool {
                    return $this->owner->fileReferenceCapability;
                }
                public function listForTransaction(int $transactionId, string $uid): array {
                    return $transactionId === 55 && $uid === 'alice' ? $this->owner->attachments : [];
                }
                public function linkExistingFile(int $transactionId, string $uid, int $fileId, string $etag): array {
                    if ($transactionId !== 55 || $uid !== 'alice' || $fileId !== 120 || $etag !== 'receipt-etag') {
                        throw new \LogicException('Unexpected file reference.');
                    }
                    $attachment = ['id' => 80, 'sourceFileId' => $fileId];
                    $this->owner->attachments[] = $attachment;
                    return $attachment;
                }
            },
            'OCA\\BudgetCheck\\Service\\TransactionService' => new class($this) {
                public function __construct(private BudgetCheckTestServices $owner) {}
                public function validateCreatePayload(int $workspaceId, string $uid, array $payload, array $workspace, array $category, ?array $bookingStatus = null): void {}
                public function create(int $workspaceId, string $uid, array $payload, array $workspace, array $category, ?array $bookingStatus = null): array {
                    $this->owner->transactionCreates[] = [$workspaceId, $uid, $payload];
                    return ['id' => 55, 'version' => 1, 'direction' => $payload['direction'], 'bookingDate' => $payload['bookingDate'], 'amount' => ['minor' => $payload['amountMinor']]];
                }
                public function hasLiveOccurrenceForRecurringDate(int $workspaceId, int $ruleId, string $date, bool $planned): bool {
                    return false;
                }
                public function isMonthClosed(int $workspaceId, string $month): bool {
                    return false;
                }
                public function listForWorkspace(int $workspaceId, string $uid, array $filters, array $workspace): array {
                    return ['items' => [['id' => 55, 'title' => 'Parts']], 'window' => [], 'total' => 1];
                }
                public function loadForWorkspace(int $transactionId, int $workspaceId): ?array {
                    return $transactionId === 55 && $workspaceId === 4 ? [
                        'id' => 55, 'workspace_id' => 4, 'version' => 1, 'direction' => 'expense',
                        'booking_date' => '2026-12-01', 'amount_minor' => 10000, 'title' => 'Parts', 'notes' => null,
                        'deleted_at' => null, 'category_id' => 9, 'created_by' => 'alice', 'created_at' => '2026-12-01T10:00:00+00:00',
                        'is_special' => false, 'external_ref' => null, 'payee_id' => null, 'booking_status_id' => null,
                        'is_planned' => true, 'recurring_rule_id' => 61,
                        'entry_amount_basis' => 'simple', 'vat_rate_bp' => null, 'net_amount_minor' => null,
                        'vat_amount_minor' => null, 'gross_amount_minor' => null,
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


final class BudgetCheckDebtPlanFixture {
    private array $debt = [
        'id' => 1, 'title' => 'Advance', 'currency' => 'EUR', 'currencyDecimals' => 2, 'outstandingMinor' => 12005,
    ];
    private array $settlement = ['id' => 1, 'amountMinor' => 702];

    public function supportsInternalDebts(): bool { return true; }

    public function legacyImportStatus(int $workspaceId, string $uid, array $legacy): never {
        throw new \LogicException('The plan fixture contains no legacy debts.');
    }

    public function importLegacy(int $workspaceId, string $uid, array $legacy): never {
        throw new \LogicException('The plan fixture contains no legacy debts.');
    }

    public function prepareCreate(int $workspaceId, string $uid, array $input): array {
        return ['after' => array_intersect_key($input, array_flip(['title', 'debtorId', 'creditorId', 'amountMinor', 'incurredOn']))];
    }

    public function createForWorkspace(int $workspaceId, string $uid, array $input): array {
        return $this->debt;
    }

    public function readForWorkspace(int $workspaceId, int $debtId, string $uid, int $afterId, int $limit): array {
        return ['debt' => $this->debt, 'settlements' => [$this->settlement]];
    }

    public function prepareSettlement(int $workspaceId, int $debtId, string $uid, int $amountMinor, string $paidOn, string $settlementType = 'payment', ?string $concept = null): array {
        return ['before' => $this->debt, 'after' => [
            'amountMinor' => $amountMinor, 'outstandingMinor' => 11303, 'paidOn' => $paidOn,
            'settlementType' => $settlementType, 'concept' => $concept,
        ]];
    }

    public function settleForWorkspace(int $workspaceId, int $debtId, string $uid, int $amount, string $paidOn, string $settlementType = 'payment', ?string $concept = null): array {
        $this->debt['outstandingMinor'] = 11303;
        return ['debt' => $this->debt, 'settlement' => $this->settlement];
    }

    public function prepareCancellation(int $workspaceId, int $debtId, string $uid, string $reason): array {
        return ['before' => $this->debt, 'after' => ['reason' => $reason]];
    }

    public function prepareReversal(int $workspaceId, int $debtId, int $settlementId, string $uid, string $reason): array {
        return [
            'before' => $this->debt, 'settlement' => $this->settlement,
            'after' => ['reason' => $reason, 'outstandingMinor' => 12005],
        ];
    }
}
