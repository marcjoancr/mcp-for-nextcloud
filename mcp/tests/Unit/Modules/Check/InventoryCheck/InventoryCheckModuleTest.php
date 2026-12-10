<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\InventoryCheck;

use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckDestinationAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\InventoryCheckModule;
use OCA\Mcp\Modules\Check\InventoryCheck\InventoryCheckToolCatalog;
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckReader;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckAdjustments;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckTransfers;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckMovements;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckLinkedIssues;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckMasterData;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\App\IAppManager;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class InventoryCheckModuleTest extends TestCase {
    use AssertsReadablePlans;

    public function testItPublishesThreeAclScopedReadToolsAndOneConfirmedWrite(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame([
            'inventorycheck_list_locations',
            'inventorycheck_list_items',
            'inventorycheck_list_balances',
            'inventorycheck_list_movement_history',
            'inventorycheck_read_item',
            'inventorycheck_create_location',
            'inventorycheck_update_location',
            'inventorycheck_create_item',
            'inventorycheck_update_item',
            'inventorycheck_adjust_stock',
            'inventorycheck_transfer_stock',
            'inventorycheck_post_stock_movement',
            'inventorycheck_issue_to_project',
            'inventorycheck_issue_to_maintenance',
            'inventorycheck_list_order_sheets',
            'inventorycheck_read_order_sheet',
            'inventorycheck_list_replenishment_plan',
            'inventorycheck_list_reservations',
            'inventorycheck_read_reservation',
            'inventorycheck_list_loans',
            'inventorycheck_cancel_reservation',
        ], array_keys($definitions));
        foreach (array_slice($definitions, 0, 3) as $definition) {
            self::assertTrue($definition['annotations']['readOnlyHint']);
            self::assertFalse($definition['annotations']['destructiveHint']);
            self::assertTrue($definition['annotations']['idempotentHint']);
        }
        self::assertSame(100, $definitions['inventorycheck_list_items']['inputSchema']['properties']['limit']['maximum']);
        self::assertFalse($definitions['inventorycheck_adjust_stock']['annotations']['readOnlyHint']);
        self::assertArrayHasKey('confirm', ToolPublication::present(InventoryCheckToolCatalog::definitions()['inventorycheck_adjust_stock'])['inputSchema']['properties']);
        foreach (['inventorycheck_create_location', 'inventorycheck_update_location', 'inventorycheck_create_item', 'inventorycheck_update_item'] as $name) {
            $definition = ToolPublication::present(InventoryCheckToolCatalog::definitions()[$name]);
            self::assertFalse($definition['annotations']['readOnlyHint']);
            self::assertArrayHasKey('confirm', $definition['inputSchema']['properties']);
            self::assertFalse($definition['inputSchema']['additionalProperties']);
        }
    }

    public function testReadToolsClampPagingAndProjectOnlySafeFields(): void {
        [$module, $native] = $this->fixture();

        $locations = $module->call('inventorycheck_list_locations', ['limit' => 999, 'offset' => 0], 'alice')['structuredContent'];
        self::assertSame(100, $native->calls['locations'][0][2]);
        self::assertSame(['id' => 4, 'code' => 'WH-A', 'name' => 'Warehouse A', 'kind' => 'warehouse', 'active' => true], $locations['items'][0]);

        $items = $module->call('inventorycheck_list_items', ['limit' => 999, 'offset' => 0], 'alice')['structuredContent'];
        self::assertSame(100, $native->calls['items'][0][4]);
        self::assertSame([
            'id' => 6, 'sku' => 'SKU-6', 'name' => 'Cable', 'description' => 'Patch cable', 'uom' => 'each',
            'reorderLevel' => '2', 'targetStock' => '4', 'active' => true, 'totalQty' => '3',
        ], $items['items'][0]);
        self::assertArrayNotHasKey('lastPriceMinor', $items['items'][0]);
        self::assertArrayNotHasKey('supplierName', $items['items'][0]);

        $history = $module->call('inventorycheck_list_movement_history', ['from' => 100, 'to' => 500], 'alice')['structuredContent'];
        self::assertSame(1, $history['total']);
        self::assertSame(['id' => 91, 'itemId' => 6, 'locationId' => 4, 'kind' => 'receive', 'qtyDelta' => 2, 'qtyAfter' => 5, 'reason' => 'restock', 'createdAt' => 200], $history['items'][0]);

        $projectHistory = $module->call('inventorycheck_list_movement_history', ['projectId' => 33], 'alice')['structuredContent'];
        self::assertSame(1, $projectHistory['total']);
        self::assertArrayNotHasKey('refId', $projectHistory['items'][0]);

        $maintenanceHistory = $module->call('inventorycheck_list_movement_history', ['maintenanceId' => 83], 'alice')['structuredContent'];
        self::assertSame(['maint_wo', 83], $native->calls['movementReference']);
        self::assertSame(1, $maintenanceHistory['total']);
        self::assertArrayNotHasKey('refId', $maintenanceHistory['items'][0]);

        $balances = $module->call('inventorycheck_list_balances', ['locationId' => 4], 'alice')['structuredContent'];
        self::assertSame(4, $native->calls['balances'][0][2]);
        self::assertSame(['id' => 9, 'itemId' => 6, 'locationId' => 4, 'qty' => '3'], $balances['items'][0]);
    }

    public function testUnsupportedVersionAndAppPolicyHideTheModule(): void {
        [$old] = $this->fixture('1.6.1');
        self::assertFalse($old->permits('alice'));
        [$denied] = $this->fixture('1.6.0', false);
        self::assertFalse($denied->permits('alice'));
    }

    public function testEveryCallRechecksNativeAppAccess(): void {
        [$module, $native] = $this->fixture();
        $native->allowed = false;

        $this->expectException(ToolFailure::class);
        $module->call('inventorycheck_list_items', [], 'alice');
    }

    public function testAdjustmentRequiresApprovalAndReplayDoesNotNotifyTwice(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = [
            'itemId' => 6, 'locationId' => 4, 'delta' => 1.25,
            'reason' => 'Cycle count', 'reasonCode' => 'inventur', 'lotCode' => null,
        ];

        $plan = $module->call('inventorycheck_adjust_stock', $arguments, 'alice')['structuredContent'];
        $otherPlan = $module->call('inventorycheck_transfer_stock', [
            'itemId' => 6, 'fromLocationId' => 4, 'toLocationId' => 5, 'quantity' => 1,
        ], 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, $this->readablePlans($module, [
            'inventorycheck_adjust_stock' => $plan,
        ]));
        self::assertTrue($plan['requiresConfirmation']);
        self::assertSame('+1.25', $plan['change']['delta']);
        self::assertSame(3, $plan['change']['quantityScale']);
        self::assertSame('Cycle count', $plan['change']['reason']);
        self::assertSame(0, $native->adjustCalls);
        self::assertSame(0, $native->notifications);

        $confirmed = $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call('inventorycheck_adjust_stock', $confirmed, 'alice')['structuredContent'];
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(1250, $native->adjustArguments['qtyDelta']);
        self::assertSame(false, $native->adjustArguments['notifyLowStock']);
        self::assertSame(1, $native->adjustCalls);
        self::assertSame(1, $native->notifications);

        $replay = $module->call('inventorycheck_adjust_stock', $confirmed, 'alice')['structuredContent'];
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame(['item_id' => 6, 'location_id' => 4, 'movement_id' => 12], $replay['operation']['resource_refs']);
        self::assertSame(1, $native->adjustCalls);
        self::assertSame(1, $native->notifications);

        $native->office = false;
        $this->expectException(ToolFailure::class);
        $module->call('inventorycheck_adjust_stock', $confirmed, 'alice');
    }

    public function testTransferRequiresConfirmationAndUsesNativeAtomicTwoLocationMovement(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['itemId' => 6, 'fromLocationId' => 4, 'toLocationId' => 5, 'quantity' => 1.25, 'reason' => 'Job 14'];
        $plan = $module->call('inventorycheck_transfer_stock', $arguments, 'alice')['structuredContent'];
        $otherPlan = $module->call('inventorycheck_adjust_stock', ['itemId' => 6, 'locationId' => 4, 'delta' => 1], 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, $this->readablePlans($module, [
            'inventorycheck_transfer_stock' => $plan,
        ]));
        self::assertSame('1.25', $plan['transfer']['quantity']);
        self::assertSame(0, $native->transferCalls);
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $module->call('inventorycheck_transfer_stock', $confirmed, 'alice')['structuredContent'];
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(1250, $native->transferArguments['qty']);
        self::assertSame(['item_id' => 6, 'from_location_id' => 4, 'to_location_id' => 5, 'out_movement_id' => 20, 'in_movement_id' => 21], $result['operation']['resource_refs']);
        self::assertSame(1, $native->transferCalls);
        $native->allowed = false;
        $this->expectException(ToolFailure::class);
        $module->call('inventorycheck_transfer_stock', $confirmed, 'alice');
    }

    public function testNonOfficeUserCannotPreviewAnAdjustment(): void {
        [$module] = $this->writeFixture(office: false);

        $this->expectException(ToolFailure::class);
        $module->call('inventorycheck_adjust_stock', ['itemId' => 6, 'locationId' => 4, 'delta' => 1], 'alice');
    }

    public function testIssueToProjectUsesAuthorizedIdAndFixedNativeReference(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['itemId' => 6, 'locationId' => 4, 'destinationId' => 73, 'quantity' => 2, 'reason' => 'Project material'];
        $plan = $module->call('inventorycheck_issue_to_project', $arguments, 'alice')['structuredContent'];
        self::assertSame('Project 73', $plan['issue']['destinationLabel']);
        self::assertSame(0, $native->issueRefCalls);
        $result = $module->call('inventorycheck_issue_to_project', $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame('project', $native->issueRefArguments['refType']);
        self::assertSame(73, $native->issueRefArguments['refId']);
        self::assertSame(false, $native->issueRefArguments['notifyLowStock']);
        self::assertSame(['item_id' => 6, 'location_id' => 4, 'movement_id' => 42, 'destination_project_id' => 73], $result['operation']['resource_refs']);
    }

    public function testCrossIssueFailsClosedWhenNativeFlangeFeatureIsDisabledAtConfirmation(): void {
        [$module, $native, $configData] = $this->writeFixture();
        $arguments = ['itemId' => 6, 'locationId' => 4, 'destinationId' => 73, 'quantity' => 1];
        $plan = $module->call('inventorycheck_issue_to_project', $arguments, 'alice')['structuredContent'];
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $configData->app['inventorycheck']['project_flange_enabled'] = '0';
        try {
            $module->call('inventorycheck_issue_to_project', $confirmed, 'alice');
            self::fail('A disabled native flange must block writes.');
        } catch (ToolFailure) {
            self::assertSame(0, $native->issueRefCalls);
        }
    }

    public function testCrossIssueFailsClosedOnReplayAfterNativeFlangeIsDisabled(): void {
        [$module, $native, $configData] = $this->writeFixture();
        $arguments = ['itemId' => 6, 'locationId' => 4, 'destinationId' => 73, 'quantity' => 1];
        $plan = $module->call('inventorycheck_issue_to_project', $arguments, 'alice')['structuredContent'];
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $module->call('inventorycheck_issue_to_project', $confirmed, 'alice');
        self::assertSame(1, $native->issueRefCalls);
        $configData->app['inventorycheck']['project_flange_enabled'] = '0';
        $this->expectException(ToolFailure::class);
        $module->call('inventorycheck_issue_to_project', $confirmed, 'alice');
    }

    public function testReceiveUsesNativeLedgerAndExactStorageQuantity(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['direction' => 'receive', 'itemId' => 6, 'locationId' => 4, 'quantity' => 1.25, 'reason' => 'Restock'];
        $plan = $module->call('inventorycheck_post_stock_movement', $arguments, 'alice')['structuredContent'];
        self::assertSame('1.25', $plan['movement']['quantity']);
        self::assertSame(0, $native->receiveCalls);
        $result = $module->call('inventorycheck_post_stock_movement', $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(1250, $native->receiveArguments['qty']);
        self::assertFalse($native->receiveArguments['notifyLowStock']);
        self::assertSame(['item_id' => 6, 'location_id' => 4, 'movement_id' => 31], $result['operation']['resource_refs']);
        self::assertSame(1, $native->notifications);
    }

    public function testNativeAdjustmentFailureDoesNotTriggerLowStockNotification(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['itemId' => 6, 'locationId' => 4, 'delta' => 1, 'reasonCode' => 'correction'];
        $plan = $module->call('inventorycheck_adjust_stock', $arguments, 'alice')['structuredContent'];
        $native->failAdjustment = true;

        try {
            $module->call('inventorycheck_adjust_stock', $arguments + [
                'confirm' => true,
                'plan_state' => $plan['plan_state'],
                'operation_id' => $plan['operation_id'],
            ], 'alice');
            self::fail('A failed native adjustment must be reported as a safe tool failure.');
        } catch (ToolFailure) {
            self::assertSame(0, $native->notifications);
        }
    }

    public function testNotificationFailureDoesNotHideCommittedAdjustment(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['itemId' => 6, 'locationId' => 4, 'delta' => 1, 'reasonCode' => 'correction'];
        $plan = $module->call('inventorycheck_adjust_stock', $arguments, 'alice')['structuredContent'];
        $native->failNotification = true;

        $result = $module->call('inventorycheck_adjust_stock', $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];

        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(1, $native->adjustCalls);
        self::assertSame(1, $native->notifications);
    }

    public function testAdjustmentUsesWholeUnitStorageWhenFractionalScaleIsDisabled(): void {
        [$module, $native] = $this->writeFixture(scale: 0);
        $arguments = ['itemId' => 6, 'locationId' => 4, 'delta' => 1, 'reasonCode' => 'correction'];
        $plan = $module->call('inventorycheck_adjust_stock', $arguments, 'alice')['structuredContent'];
        self::assertSame(0, $plan['change']['quantityScale']);
        self::assertSame('+1', $plan['change']['delta']);

        $result = $module->call('inventorycheck_adjust_stock', $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame('succeeded', $result['operation']['state']);
        self::assertSame(1, $native->adjustArguments['qtyDelta']);
    }

    public function testRequiredNativeReasonCodeHasClearClientSafeValidation(): void {
        [$module] = $this->writeFixture(reasonCodeRequired: true);
        try {
            $module->call('inventorycheck_adjust_stock', ['itemId' => 6, 'locationId' => 4, 'delta' => 1], 'alice');
            self::fail('A required InventoryCheck reason code must be supplied.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('reason code', strtolower($exception->getMessage()));
        }
    }

    public function testItemAndLocationMasterDataWritesRequireConfirmationAndOfficeAccess(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['sku' => 'SKU-NEW', 'name' => 'New cable', 'uom' => 'm'];
        $plan = $module->call('inventorycheck_create_item', $arguments, 'alice')['structuredContent'];
        self::assertTrue($plan['requiresConfirmation']);
        self::assertSame(0, $native->createItemCalls);
        $result = $module->call('inventorycheck_create_item', $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame(70, $result['id']);
        self::assertSame('SKU-NEW', $native->createItemArguments['sku']);
        self::assertSame('SKU-NEW', $native->createItemArguments['scanCode']);
        self::assertSame('SKU-NEW', $result['record']['sku']);
        self::assertArrayNotHasKey('lastPriceMinor', $result['record']);
        self::assertArrayNotHasKey('supplierName', $result['record']);

        $locationArguments = ['code' => 'WH-NEW', 'name' => 'New warehouse', 'kind' => 'warehouse'];
        $locationPlan = $module->call('inventorycheck_create_location', $locationArguments, 'alice')['structuredContent'];
        $location = $module->call('inventorycheck_create_location', $locationArguments + [
            'confirm' => true, 'plan_state' => $locationPlan['plan_state'], 'operation_id' => $locationPlan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame(71, $location['id']);
        self::assertSame('WH-NEW', $native->createLocationArguments['code']);
        self::assertArrayNotHasKey('notes', $location['record']);

        $native->office = false;
        $this->expectException(ToolFailure::class);
        $module->call('inventorycheck_create_item', $arguments, 'alice');
    }

    public function testItemAndLocationUpdatesUseOnlyTheRequestedAllowlistedFields(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['itemId' => 6, 'name' => 'Updated cable'];
        $plan = $module->call('inventorycheck_update_item', $arguments, 'alice')['structuredContent'];
        self::assertSame('Cable', $plan['before']['name']);
        $result = $module->call('inventorycheck_update_item', $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame(6, $result['id']);
        self::assertSame(['name' => 'Updated cable'], $native->updateItemArguments);

        $arguments = ['locationId' => 4, 'name' => 'Updated warehouse'];
        $plan = $module->call('inventorycheck_update_location', $arguments, 'alice')['structuredContent'];
        self::assertSame('Warehouse A', $plan['before']['name']);
        $result = $module->call('inventorycheck_update_location', $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame(4, $result['id']);
        self::assertSame(['name' => 'Updated warehouse'], $native->updateLocationArguments);
    }

    public function testLocationNotesChangedAfterPreviewRequireARefreshedConfirmation(): void {
        [$module, $native] = $this->writeFixture();
        $arguments = ['locationId' => 4, 'notes' => 'Updated note'];
        $plan = $module->call('inventorycheck_update_location', $arguments, 'alice')['structuredContent'];
        self::assertSame('internal note', $plan['before']['notes']);

        $native->locationNotes = 'Changed by another user';
        $this->expectException(PlanChanged::class);
        $module->call('inventorycheck_update_location', $arguments + [
            'confirm' => true,
            'plan_state' => $plan['plan_state'],
            'operation_id' => $plan['operation_id'],
        ], 'alice');
    }

    public function testTheApprovalShowsTheBarcodeAndLocationNotes(): void {
        [$module] = $this->writeFixture();
        $barcode = 'SCAN-NEW-007';
        $item = $module->preview('inventorycheck_update_item', ['itemId' => 6, 'scanCode' => $barcode], 'alice');
        self::assertStringContainsString($barcode, (string)$module->renderPlan('inventorycheck_update_item', $item));

        $note = '<b>Restricted shelf</b>';
        $location = $module->preview('inventorycheck_update_location', ['locationId' => 4, 'notes' => $note], 'alice');
        $text = (string)$module->renderPlan('inventorycheck_update_location', $location);
        self::assertStringContainsString('Restricted shelf', $text);
        self::assertStringNotContainsString('<b>', $text);
    }

    private function readablePlans(InventoryCheckModule $module, array $plans): array {
        $arguments = [
            'inventorycheck_create_location' => ['code' => 'WH-NEW', 'name' => 'New warehouse'],
            'inventorycheck_update_location' => ['locationId' => 4, 'name' => 'Updated warehouse'],
            'inventorycheck_create_item' => ['sku' => 'SKU-NEW', 'name' => 'New item'],
            'inventorycheck_update_item' => ['itemId' => 6, 'name' => 'Updated item'],
            'inventorycheck_adjust_stock' => ['itemId' => 6, 'locationId' => 4, 'delta' => 1],
            'inventorycheck_transfer_stock' => ['itemId' => 6, 'fromLocationId' => 4, 'toLocationId' => 5, 'quantity' => 1],
            'inventorycheck_post_stock_movement' => ['direction' => 'receive', 'itemId' => 6, 'locationId' => 4, 'quantity' => 1],
            'inventorycheck_issue_to_project' => ['itemId' => 6, 'locationId' => 4, 'destinationId' => 73, 'quantity' => 1],
            'inventorycheck_issue_to_maintenance' => ['itemId' => 6, 'locationId' => 4, 'destinationId' => 83, 'quantity' => 1],
        ];
        foreach ($arguments as $name => $input) {
            if (!isset($plans[$name])) { $plans[$name] = $module->call($name, $input, 'alice')['structuredContent']; }
        }
        $plans['inventorycheck_cancel_reservation'] ??= [
            'target' => ['reservationId' => 17],
            'before' => ['itemName' => 'Cable', 'locationName' => 'Warehouse A', 'qty' => '1.25'],
            'after' => ['status' => 'cancelled'],
        ];
        return $plans;
    }

    /** @return array{InventoryCheckModule, InventoryCheckFakeServices} */
    private function fixture(string $version = '1.6.0', bool $allowed = true): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);

        $native = new InventoryCheckFakeServices($allowed);
        $services = new InventoryCheckNativeServices(static fn (string $class): object => $native->service($class));
        $access = new InventoryCheckAccess($apps, $users, $services);
        $configData = new InMemoryConfig();
        $configData->app['inventorycheck']['project_flange_enabled'] = '1';
        $configData->app['inventorycheck']['maint_flange_enabled'] = '1';
        $config = $configData->mock($this);
        $rules = new InventoryCheckFakeRules($config);
        $reader = new InventoryCheckReader($access, $services, $rules);
        $database = new SqliteDatabase($this, [new Version002700Date20261107000000()]);
        $db = $database->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState($config);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (array $tool, string $uid): bool => true);
        $adjustments = new InventoryCheckAdjustments($access, $services, $rules);
        $transfers = new InventoryCheckTransfers($access, $services, $rules);
        $movements = new InventoryCheckMovements($access, $services, $rules);
        $destinations = new InventoryCheckDestinationAccess(static fn (string $uid, int $id): array => ['id' => $id, 'label' => 'Project ' . $id], static fn (string $uid, int $id): array => ['id' => $id, 'label' => 'WO-' . $id]);
        $linkedIssues = new InventoryCheckLinkedIssues($access, $services, $rules, $destinations);
        $masterData = new InventoryCheckMasterData($access, $services, $rules);
        $factories = [];
        foreach (InventoryCheckToolCatalog::classes() as $tool) {
            $factories[$tool::definition()->name] = match ($tool) {
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\AdjustStock::class => static fn (): Tool => new $tool($writes, $adjustments, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\TransferStock::class => static fn (): Tool => new $tool($writes, $transfers, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\PostStockMovement::class => static fn (): Tool => new $tool($writes, $movements, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\IssueToProject::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\IssueToMaintenance::class => static fn (): Tool => new $tool($writes, $linkedIssues, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\CreateLocation::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\UpdateLocation::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\CreateItem::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\UpdateItem::class => static fn (): Tool => new $tool($writes, $masterData),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListMovementHistory::class => static fn (): Tool => new $tool($reader, $destinations, static fn (array $definition, string $uid): bool => true),
                default => static fn (): Tool => new $tool($reader),
            };
        }
        return [new InventoryCheckModule($factories, $access), $native];
    }

    /** @return array{InventoryCheckModule, InventoryCheckFakeServices} */
    private function writeFixture(bool $office = true, int $scale = 3, bool $reasonCodeRequired = false): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn('1.6.0');
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn(true);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);

        $native = new InventoryCheckFakeServices(true, $office);
        $services = new InventoryCheckNativeServices(static fn (string $class): object => $native->service($class));
        $access = new InventoryCheckAccess($apps, $users, $services);
        $configData = new InMemoryConfig();
        $configData->app['inventorycheck']['project_flange_enabled'] = '1';
        $configData->app['inventorycheck']['maint_flange_enabled'] = '1';
        $config = $configData->mock($this);
        $rules = new InventoryCheckFakeRules($config, $scale, $reasonCodeRequired);
        $reader = new InventoryCheckReader($access, $services, $rules);

        $database = new SqliteDatabase($this, [new Version002700Date20261107000000()]);
        $db = $database->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState($config);
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writes = new CheckLocalWrite($states, $journal, $db, static fn (array $tool, string $uid): bool => true);
        $adjustments = new InventoryCheckAdjustments($access, $services, $rules);
        $transfers = new InventoryCheckTransfers($access, $services, $rules);
        $movements = new InventoryCheckMovements($access, $services, $rules);
        $destinations = new InventoryCheckDestinationAccess(static fn (string $uid, int $id): array => ['id' => $id, 'label' => 'Project ' . $id], static fn (string $uid, int $id): array => ['id' => $id, 'label' => 'WO-' . $id]);
        $linkedIssues = new InventoryCheckLinkedIssues($access, $services, $rules, $destinations);
        $masterData = new InventoryCheckMasterData($access, $services, $rules);
        $factories = [];
        foreach (InventoryCheckToolCatalog::classes() as $tool) {
            $factories[$tool::definition()->name] = match ($tool) {
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\AdjustStock::class => static fn (): Tool => new $tool($writes, $adjustments, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\TransferStock::class => static fn (): Tool => new $tool($writes, $transfers, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\PostStockMovement::class => static fn (): Tool => new $tool($writes, $movements, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\IssueToProject::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\IssueToMaintenance::class => static fn (): Tool => new $tool($writes, $linkedIssues, $services),
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\CreateLocation::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\UpdateLocation::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\CreateItem::class,
                \OCA\Mcp\Modules\Check\InventoryCheck\Tools\UpdateItem::class => static fn (): Tool => new $tool($writes, $masterData),
                default => static fn (): Tool => new $tool($reader),
            };
        }
        return [new InventoryCheckModule($factories, $access), $native, $configData];
    }
}

final class InventoryCheckFakeServices {
    public array $calls = [];
    public int $adjustCalls = 0;
    public int $notifications = 0;
    public int $transferCalls = 0;
    public int $receiveCalls = 0;
    public int $issueRefCalls = 0;
    public int $createItemCalls = 0;
    public int $createLocationCalls = 0;
    public array $createItemArguments = [];
    public array $createLocationArguments = [];
    public array $updateItemArguments = [];
    public array $updateLocationArguments = [];
    public string $locationNotes = 'internal note';
    public array $receiveArguments = [];
    public array $issueRefArguments = [];
    public array $transferArguments = [];
    public array $adjustArguments = [];
    public bool $failAdjustment = false;
    public bool $failNotification = false;

    public function __construct(public bool $allowed = true, public bool $office = true) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\InventoryCheck\\Service\\AccessControlService' => new class($this) {
                public function __construct(private InventoryCheckFakeServices $owner) {}
                public function canUseApp(string $uid): bool { return $this->owner->allowed; }
                public function isOffice(string $uid): bool { return $this->owner->office; }
                public function requireAppUser(string $uid): void {
                    if (!$this->owner->allowed) {
                        throw new \RuntimeException('denied');
                    }
                }
            },
            'OCA\\InventoryCheck\\Service\\LocationService' => new class($this) {
                public function __construct(private InventoryCheckFakeServices $owner) {}
                public function list(string $uid, ?bool $active, int $limit, int $offset, string $q = ''): array {
                    $this->owner->calls['locations'][] = func_get_args();
                    return ['data' => [[
                        'id' => 4, 'code' => 'WH-A', 'name' => 'Warehouse A', 'kind' => 'warehouse',
                        'active' => true, 'parentId' => null, 'notes' => 'internal note',
                    ]], 'total' => 1, 'limit' => $limit, 'offset' => $offset];
                }
                public function get(string $uid, int $id): array {
                    return ['id' => $id, 'code' => 'WH-A', 'name' => 'Warehouse A', 'notes' => $this->owner->locationNotes, 'active' => true];
                }
                public function create(string $uid, array $input): array {
                    ++$this->owner->createLocationCalls;
                    $this->owner->createLocationArguments = $input;
                    return $input + ['id' => 71, 'active' => true, 'notes' => 'private'];
                }
                public function update(string $uid, int $id, array $input): array {
                    $this->owner->updateLocationArguments = $input;
                    return $input + ['id' => $id, 'code' => 'WH-A', 'name' => 'Updated', 'active' => true];
                }
            },
            'OCA\\InventoryCheck\\Service\\ItemService' => new class($this) {
                public function __construct(private InventoryCheckFakeServices $owner) {}
                public function list(string $uid, string $q, ?bool $active, bool $lowStock, int $limit, int $offset): array {
                    $this->owner->calls['items'][] = func_get_args();
                    return ['data' => [[
                        'id' => 6, 'sku' => 'SKU-6', 'scanCode' => 'private-scan', 'name' => 'Cable',
                        'description' => 'Patch cable', 'uom' => 'each', 'reorderLevel' => 2000, 'targetStock' => 4000,
                        'active' => true, 'totalQty' => 3000, 'lastPriceMinor' => 1000, 'supplierName' => 'Private supplier',
                    ]], 'total' => 1, 'limit' => $limit, 'offset' => $offset];
                }
                public function get(string $uid, int $id): array {
                    return ['id' => $id, 'sku' => 'SKU-6', 'name' => 'Cable', 'trackMode' => 'none', 'active' => true];
                }
                public function create(string $uid, array $input): array {
                    ++$this->owner->createItemCalls;
                    $this->owner->createItemArguments = $input;
                    return $input + ['id' => 70, 'active' => true, 'lastPriceMinor' => 12345, 'supplierName' => 'Private supplier'];
                }
                public function update(string $uid, int $id, array $input): array {
                    $this->owner->updateItemArguments = $input;
                    return $input + ['id' => $id, 'sku' => 'SKU-6', 'name' => 'Updated', 'active' => true];
                }
            },
            'OCA\\InventoryCheck\\Service\\BalanceService' => new class($this) {
                public function __construct(private InventoryCheckFakeServices $owner) {}
                public function list(string $uid, ?int $itemId, ?int $locationId, bool $nonZero, int $limit, int $offset): array {
                    $this->owner->calls['balances'][] = func_get_args();
                    return ['data' => [['id' => 9, 'itemId' => 6, 'locationId' => 4, 'qty' => 3000, 'updatedAt' => 100]],
                        'total' => 1, 'limit' => $limit, 'offset' => $offset];
                }
            },
            'OCA\\InventoryCheck\\Service\\MovementService' => new class($this) {
                public function __construct(private InventoryCheckFakeServices $owner) {}
                public function adjust(string $actorUid, int $itemId, int $locationId, string $mode, ?int $qty, ?int $qtyDelta, ?string $reason, ?string $lotCode = null, bool $notifyLowStock = true, ?string $reasonCode = null): array {
                    ++$this->owner->adjustCalls;
                    $this->owner->adjustArguments = compact('actorUid', 'itemId', 'locationId', 'mode', 'qty', 'qtyDelta', 'reason', 'lotCode', 'notifyLowStock', 'reasonCode');
                    if ($this->owner->failAdjustment) {
                        throw new \RuntimeException('native adjustment failed');
                    }
                    return ['movements' => [['id' => 12, 'itemId' => $itemId]], 'balances' => [['itemId' => $itemId, 'locationId' => $locationId, 'qty' => 2250]]];
                }
                public function notifyLowStockAfterChange(int $itemId): void {
                    ++$this->owner->notifications;
                    if ($this->owner->failNotification) {
                        throw new \RuntimeException('notification delivery failed');
                    }
                }
                public function transfer(string $actorUid, int $itemId, int $fromLocationId, int $toLocationId, int $qty, ?string $reason, ?string $lotCode = null, ?string $locationCode = null, ?string $toLocationCode = null): array {
                    ++$this->owner->transferCalls;
                    $this->owner->transferArguments = compact('actorUid', 'itemId', 'fromLocationId', 'toLocationId', 'qty', 'reason', 'lotCode');
                    return ['movements' => [['id' => 20], ['id' => 21]], 'balances' => []];
                }
                public function receive(string $actorUid, int $itemId, int $locationId, int $qty, ?string $reason, ?string $lotCode = null, bool $notifyLowStock = true): array {
                    ++$this->owner->receiveCalls;
                    $this->owner->receiveArguments = compact('actorUid', 'itemId', 'locationId', 'qty', 'reason', 'lotCode', 'notifyLowStock');
                    return ['movements' => [['id' => 31]], 'balances' => []];
                }
                public function issueWithRef(string $actorUid, int $itemId, int $locationId, int $qty, ?string $reason, string $refType, int $refId, bool $notifyLowStock = true): array {
                    ++$this->owner->issueRefCalls;
                    $this->owner->issueRefArguments = compact('actorUid', 'itemId', 'locationId', 'qty', 'reason', 'refType', 'refId', 'notifyLowStock');
                    return ['movements' => [['id' => 42]], 'balances' => []];
                }
                public function list(string $actorUid, ?string $kind, ?int $itemId, ?int $locationId, ?int $from, ?int $to, ?string $transferGroup, int $limit, int $offset, ?string $reasonCode = null): array {
                    return ['data' => [['id' => 91, 'itemId' => 6, 'locationId' => 4, 'kind' => 'receive', 'qtyDelta' => 2, 'qtyAfter' => 5, 'reason' => 'restock', 'createdAt' => 200, 'refType' => 'project', 'refId' => 33, 'counterpartyLocId' => 88]], 'total' => 1, 'limit' => $limit, 'offset' => $offset];
                }
            },
            'OCA\\InventoryCheck\\Db\\MovementMapper' => new class($this) {
                public function findByRef(string $refType, int $refId): array {
                    $this->owner->calls['movementReference'] = [$refType, $refId];
                    if (!in_array([$refType, $refId], [['project', 33], ['maint_wo', 83]], true)) { return []; }
                    return [new class {
                        public function toApi(): array {
                            return ['id' => 91, 'itemId' => 6, 'locationId' => 4, 'kind' => 'issue', 'qtyDelta' => -2, 'qtyAfter' => 3, 'reason' => null, 'createdAt' => 200, 'refType' => 'maint_wo', 'refId' => 83, 'counterpartyLocId' => null];
                        }
                    }];
                }
                public function __construct(private InventoryCheckFakeServices $owner) {}
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}

final class InventoryCheckFakeRules extends InventoryCheckNativeRules {
    public array $inputs = [];

    public function __construct(\OCP\IConfig $config, public int $scale = 3, public bool $reasonCodeRequired = false) {
        parent::__construct($config);
    }

    public function currentScale(): int { return $this->scale; }

    public function toStorage(mixed $display): int {
        $this->inputs[] = $display;
        if ($this->scale === 0) {
            if (!is_numeric($display) || (float)$display !== (float)(int)$display) {
                throw new \InvalidArgumentException('Use whole quantities at scale zero.');
            }
            return (int)$display;
        }
        $raw = trim((string)$display);
        if (preg_match('/^-?\d+(\.\d{1,3})?$/', $raw) !== 1) {
            throw new \InvalidArgumentException('Invalid display quantity.');
        }
        $negative = str_starts_with($raw, '-');
        if ($negative) { $raw = substr($raw, 1); }
        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');
        $storage = ((int)$whole * 1000) + (int)str_pad($fraction, 3, '0');
        return $negative ? -$storage : $storage;
    }

    public function toDisplay(int $storage): int|string {
        if ($this->scale === 0) { return $storage; }
        $negative = $storage < 0;
        $absolute = abs($storage);
        $whole = intdiv($absolute, 1000);
        $fraction = $absolute % 1000;
        $display = $fraction === 0 ? (string)$whole : rtrim(rtrim(sprintf('%d.%03d', $whole, $fraction), '0'), '.');
        return ($negative ? '-' : '') . $display;
    }

    public function formatItem(array $item): array {
        foreach (['reorderLevel', 'targetStock', 'orderPackQty', 'onOrderQty', 'totalQty'] as $field) {
            if (is_int($item[$field] ?? null)) {
                $item[$field] = $this->toDisplay($item[$field]);
            }
        }
        return $item;
    }

    public function formatBalance(array $balance): array {
        if (is_int($balance['qty'] ?? null)) {
            $balance['qty'] = $this->toDisplay($balance['qty']);
        }
        return $balance;
    }

    public function formatMovement(array $movement): array { return $movement; }

    public function normalizeReason(?string $reason): ?string {
        $reason = trim((string)$reason);
        return $reason === '' ? null : $reason;
    }

    public function normalizeReasonCode(?string $code): ?string {
        if ($this->reasonCodeRequired && ($code === null || trim($code) === '')) {
            throw new \InvalidArgumentException('Choose an adjustment reason code required by InventoryCheck settings.');
        }
        if ($code !== null && !in_array($code, ['inventur', 'damage', 'loss', 'found', 'correction', 'other'], true)) {
            throw new \InvalidArgumentException('Invalid reason code.');
        }
        return $code;
    }

    public function normalizeLotCode(?string $code, string $trackMode): ?string {
        $code = trim((string)$code);
        if ($trackMode !== 'none' && $code === '') {
            throw new \InvalidArgumentException('A lot or serial code is required.');
        }
        if ($trackMode === 'none' && $code !== '') {
            throw new \InvalidArgumentException('Lot codes are not applicable.');
        }
        return $code === '' ? null : $code;
    }
}
