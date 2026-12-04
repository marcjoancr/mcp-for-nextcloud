<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\MaintenanceCheck;

use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Access\MaintenanceCheckAccess;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;
use OCA\Mcp\Modules\Check\MaintenanceCheck\MaintenanceCheckModule;
use OCA\Mcp\Modules\Check\MaintenanceCheck\MaintenanceCheckToolCatalog;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Reading\MaintenanceCheckReader;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ListWorkOrders;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ReadWorkOrder;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class MaintenanceCheckModuleTest extends TestCase {
    public function testItPublishesBoundedReadsAndConfirmedWrites(): void {
        [$module] = $this->fixture();
        $definitions = [];
        foreach ($module->definitions() as $definition) {
            $definitions[$definition['name']] = ToolPublication::present($definition);
        }

        self::assertSame(['maintenancecheck_list_work_orders', 'maintenancecheck_read_work_order', 'maintenancecheck_list_work_order_checklist', 'maintenancecheck_list_work_order_photos', 'maintenancecheck_create_work_order_draft', 'maintenancecheck_set_checklist_result', 'maintenancecheck_attach_existing_file_photo'], array_keys($definitions));
        self::assertSame(100, $definitions['maintenancecheck_list_work_orders']['inputSchema']['properties']['limit']['maximum']);
        foreach (array_slice($definitions, 0, 3) as $definition) {
            self::assertTrue($definition['annotations']['readOnlyHint']);
            self::assertTrue($definition['annotations']['idempotentHint']);
        }
        self::assertFalse($definitions['maintenancecheck_set_checklist_result']['annotations']['readOnlyHint']);
        self::assertArrayHasKey('confirm', $definitions['maintenancecheck_set_checklist_result']['inputSchema']['properties']);
        self::assertFalse($definitions['maintenancecheck_attach_existing_file_photo']['annotations']['readOnlyHint']);
        self::assertSame(['files' => ['read']], \OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\AttachExistingFilePhoto::definition()->grantAllOf);
    }

    public function testListBoundsNativeQueryAndOmitsPrivateFields(): void {
        [$module, $native] = $this->fixture();
        $result = $module->call('maintenancecheck_list_work_orders', [
            'limit' => 999, 'offset' => 12000, 'query' => ' pump ', 'mineOnly' => true,
        ], 'alice')['structuredContent'];

        self::assertSame('100', $native->calls['list'][0][1]['limit']);
        self::assertSame('10000', $native->calls['list'][0][1]['offset']);
        self::assertSame(10000, $result['offset']);
        self::assertSame('pump', $native->calls['list'][0][1]['q']);
        self::assertSame('1', $native->calls['list'][0][1]['mine']);
        self::assertSame([
            'id' => 7, 'number' => 'WO-2026-00007', 'kind' => 'corrective', 'status' => 'planned',
            'priority' => 'high', 'title' => 'Pump service', 'dueOn' => '2026-12-10',
            'estimatedMinutes' => 60, 'customerName' => 'Example customer', 'equipmentLabel' => 'Pump 2',
        ], $result['workOrders'][0]);
        foreach (['description', 'symptom', 'accessNotes', 'signature', 'photos', 'inspectorNote'] as $privateField) {
            self::assertArrayNotHasKey($privateField, $result['workOrders'][0]);
        }
    }

    public function testReadUsesViewerUidAndReturnsOnlySummary(): void {
        [$module, $native] = $this->fixture();
        $result = $module->call('maintenancecheck_read_work_order', ['workOrderId' => 7], 'alice')['structuredContent'];

        self::assertSame([7, 'alice'], $native->calls['get']);
        self::assertSame('WO-2026-00007', $result['workOrder']['number']);
        self::assertArrayNotHasKey('description', $result['workOrder']);
        self::assertArrayNotHasKey('signature', $result['workOrder']);
        self::assertArrayNotHasKey('photos', $result['workOrder']);
    }

    public function testChecklistReadUsesNativeExecutorGateAndReturnsOnlyChecklistFields(): void {
        [$module, $native] = $this->fixture();
        $result = $module->call('maintenancecheck_list_work_order_checklist', ['workOrderId' => 7], 'alice')['structuredContent'];
        self::assertSame(['alice', 7], $native->calls['checklistRead']);
        self::assertSame(['code' => 'inspect', 'label' => 'Inspect unit', 'required' => true, 'visible' => true, 'result' => null, 'note' => null], $result['items'][0]);
        self::assertArrayNotHasKey('private', $result['items'][0]);
    }

    public function testPhotoMetadataUsesNativeExecutionScopeAndOmitsStorageDetails(): void {
        [$module, $native] = $this->fixture();
        $result = $module->call('maintenancecheck_list_work_order_photos', ['workOrderId' => 7], 'alice')['structuredContent'];
        self::assertSame([7, 'alice'], $native->calls['photos']);
        self::assertSame(['workOrderId' => 7, 'items' => [[
            'id' => 19, 'name' => 'inspection.jpg', 'mime' => 'image/jpeg', 'sizeBytes' => 420, 'createdAt' => 123,
        ]]], $result);
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->call('maintenancecheck_list_work_order_photos', ['workOrderId' => 7], 'other');
    }

    public function testUnsupportedVersionAndNativeUserDenialHideAndBlockModule(): void {
        [$unsupported] = $this->fixture('1.3.6');
        self::assertFalse($unsupported->permits('alice'));
        [$denied] = $this->fixture('1.3.5', false);
        self::assertFalse($denied->permits('alice'));
        [$disabledUser] = $this->fixture('1.3.5', true, false);
        self::assertFalse($disabledUser->permits('alice'));

        $this->expectException(ToolFailure::class);
        $denied->call('maintenancecheck_list_work_orders', [], 'alice');
    }

    /** @return array{MaintenanceCheckModule, MaintenanceCheckFakeServices} */
    private function fixture(string $version = '1.3.5', bool $allowed = true, bool $userEnabled = true): array {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('getAppVersion')->willReturn($version);
        $apps->method('isEnabledForUser')->willReturn(true);
        $user = $this->createStub(IUser::class);
        $user->method('isEnabled')->willReturn($userEnabled);
        $users = $this->createStub(IUserManager::class);
        $users->method('get')->willReturn($user);

        $native = new MaintenanceCheckFakeServices($allowed);
        $services = new MaintenanceCheckNativeServices(static fn (string $class): object => $native->service($class));
        $access = new MaintenanceCheckAccess($apps, $users, $services);
        $reader = new MaintenanceCheckReader($access, $services);
        $factories = array_fill_keys(array_keys(MaintenanceCheckToolCatalog::definitions()), static fn (): Tool => throw new \LogicException('Draft factory unused'));
        $factories['maintenancecheck_list_work_orders'] = static fn (): Tool => new ListWorkOrders($reader);
        $factories['maintenancecheck_list_work_order_photos'] = static fn (): Tool => new \OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ListWorkOrderPhotos($reader);
        $factories['maintenancecheck_read_work_order'] = static fn (): Tool => new ReadWorkOrder($reader);
        $factories['maintenancecheck_list_work_order_checklist'] = static fn (): Tool => new \OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ReadWorkOrderChecklist($reader);
        return [new MaintenanceCheckModule($factories, $access), $native];
    }
}

final class MaintenanceCheckFakeServices {
    public array $calls = [];

    public function __construct(public bool $allowed = true) {}

    public function service(string $class): object {
        return match ($class) {
            'OCA\\MaintenanceCheck\\Service\\AccessControlService' => new class($this) {
                public function __construct(private MaintenanceCheckFakeServices $owner) {}
                public function canUseApp(string $uid): bool { return $this->owner->allowed; }
            },
            'OCA\\MaintenanceCheck\\Service\\WoEvidenceService' => new class($this) {
                public function __construct(private MaintenanceCheckFakeServices $owner) {}
                public function listPhotos(int $id, string $uid): array {
                    $this->owner->calls['photos'] = [$id, $uid];
                    if ($uid !== 'alice') {
                        throw new ToolFailure(ToolFailure::FORBIDDEN);
                    }
                    return [['id' => 19, 'workOrderId' => $id, 'name' => 'inspection.jpg', 'mime' => 'image/jpeg',
                        'sizeBytes' => 420, 'createdAt' => 123, 'fileName' => 'opaque.jpg', 'createdBy' => 'alice']];
                }
            },
            'OCA\\MaintenanceCheck\\Service\\WorkOrderService' => new class($this) {
                public function __construct(private MaintenanceCheckFakeServices $owner) {}
                public function list(string $uid, array $query): array {
                    $this->owner->calls['list'][] = func_get_args();
                    return ['data' => [$this->row()], 'total' => 1, 'limit' => $query['limit'], 'offset' => $query['offset']];
                }
                public function get(int $id, ?string $viewerUid = null): array {
                    $this->owner->calls['get'] = [$id, $viewerUid];
                    if ($viewerUid !== 'alice') {
                        throw new \RuntimeException('Native work-order access check was not called with the authenticated user.');
                    }
                    return $this->row();
                }
                private function row(): array {
                    return [
                        'id' => 7, 'number' => 'WO-2026-00007', 'kind' => 'corrective', 'status' => 'planned',
                        'priority' => 'high', 'title' => 'Pump service', 'dueOn' => '2026-12-10',
                        'estimatedMinutes' => 60, 'customerName' => 'Example customer', 'equipmentLabel' => 'Pump 2',
                        'description' => 'Detailed customer notes', 'symptom' => 'Leaks', 'accessNotes' => 'Use rear door',
                        'signature' => ['name' => 'Customer'], 'photos' => [['fileId' => 99]], 'inspectorNote' => 'Private note',
                    ];
                }
            },
            'OCA\\MaintenanceCheck\\Db\\WorkOrderMapper' => new class($this) {
                public function __construct(private MaintenanceCheckFakeServices $owner) {}
                public function findById(int $id): object { return (object)['id' => $id]; }
            },
            'OCA\\MaintenanceCheck\\Service\\WorkOrderAccessPolicy' => new class($this) {
                public function __construct(private MaintenanceCheckFakeServices $owner) {}
                public function assertCanExecute(string $uid, object $workOrder): void { $this->owner->calls['checklistRead'] = [$uid, $workOrder->id]; }
            },
            'OCA\\MaintenanceCheck\\Service\\WoChecklistService' => new class {
                public function detail(int $id): array {
                    return ['items' => [['code' => 'inspect', 'label' => 'Inspect unit', 'required' => true, 'visible' => true, 'result' => null, 'note' => null, 'private' => 'excluded']], 'assessment' => ['allowed' => false]];
                }
            },
            default => throw new \LogicException('Unexpected native service: ' . $class),
        };
    }
}
