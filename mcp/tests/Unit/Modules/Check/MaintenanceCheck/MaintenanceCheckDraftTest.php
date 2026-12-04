<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\MaintenanceCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Access\MaintenanceCheckAccess;
use OCA\Mcp\Modules\Check\MaintenanceCheck\MaintenanceCheckModule;
use OCA\Mcp\Modules\Check\MaintenanceCheck\MaintenanceCheckToolCatalog;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\CreateWorkOrderDraft;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\SetChecklistResult;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\AttachExistingFilePhoto;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\ReadWorkOrderChecklist;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Reading\MaintenanceCheckReader;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Writing\MaintenanceCheckDrafts;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Writing\MaintenanceCheckChecklist;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Writing\MaintenanceCheckPhotoAttachment;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\Mcp\AssertsReadablePlans;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class MaintenanceCheckDraftTest extends TestCase {
    use AssertsReadablePlans;

    public function testOnlyOfficeStaffCanConfirmTheDisplayedDraftAndReplay(): void {
        $service = new WorkOrderDraftFixture();
        $module = $this->build($service);
        $tool = 'maintenancecheck_create_work_order_draft';
        $arguments = ['customerId' => 3, 'title' => ' Pump repair '];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $checklistPlan = $module->call('maintenancecheck_set_checklist_result', [
            'workOrderId' => 17, 'itemCode' => 'inspect', 'result' => 'ok',
        ], 'alice')['structuredContent'];
        $photoPlan = $module->call('maintenancecheck_attach_existing_file_photo', ['workOrderId' => 17, 'fileId' => 71], 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [
            $tool => $plan,
            'maintenancecheck_set_checklist_result' => $checklistPlan,
            'maintenancecheck_attach_existing_file_photo' => $photoPlan,
        ]);
        $checklistRead = $module->call('maintenancecheck_list_work_order_checklist', ['workOrderId' => 17], 'alice')['structuredContent'];
        self::assertSame(['code' => 'inspect', 'label' => 'Inspect unit', 'result' => null, 'note' => null, 'visible' => true], $checklistRead['items'][0]);
        self::assertSame('Example customer', $plan['after']['customerName']);
        self::assertSame('draft', $plan['after']['status']);
        self::assertSame([], $service->creates);

        $confirmed = $arguments + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ];
        $result = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertSame(['id' => 17, 'number' => 'WO-2026-00017', 'status' => 'draft', 'customerId' => 3], $result['workOrder']);
        self::assertSame([['alice', ['customerId' => 3, 'title' => 'Pump repair', 'kind' => 'corrective', 'status' => 'draft'], true]], $service->creates);
        self::assertSame(['work_order_id' => 17], $result['operation']['resource_refs']);
        $retry = $module->call($tool, $confirmed, 'alice')['structuredContent'];
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $service->creates);

        $checklistArgs = ['workOrderId' => 17, 'itemCode' => 'inspect', 'result' => 'ok', 'note' => 'Seal intact'];
        $checklistPlan = $module->call('maintenancecheck_set_checklist_result', $checklistArgs, 'alice')['structuredContent'];
        $checklistResult = $module->call('maintenancecheck_set_checklist_result', $checklistArgs + [
            'confirm' => true, 'plan_state' => $checklistPlan['plan_state'], 'operation_id' => $checklistPlan['operation_id'],
        ], 'alice')['structuredContent'];
        self::assertSame('ok', $checklistResult['result']);
        self::assertSame(['work_order_id' => 17], $checklistResult['operation']['resource_refs']);
        self::assertSame(['alice', 17, 'inspect', ['result' => 'ok', 'note' => 'Seal intact']], $service->checklistCalls[0]);

        $service->office = false;
        $this->expectExceptionMessage(ToolFailure::FORBIDDEN);
        $module->call($tool, $confirmed, 'alice');
    }

    private function build(WorkOrderDraftFixture $service): MaintenanceCheckModule {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(MaintenanceCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users->method('get')->willReturn($user);
        $native = new MaintenanceCheckNativeServices(static fn (): object => $service);
        $access = new MaintenanceCheckAccess($apps, $users, $native);

        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        $writer = new CheckLocalWrite($states, $journal, $db, static fn (): bool => true);
        $file = $this->createStub(File::class);
        $file->method('getId')->willReturn(71);
        $file->method('getName')->willReturn('inspection.jpg');
        $file->method('getMimetype')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(100);
        $file->method('getEtag')->willReturn('inspection-etag');
        $file->method('isReadable')->willReturn(true);
        $folder = $this->createStub(Folder::class);
        $folder->method('getById')->with(71)->willReturn([$file]);
        $root = $this->createStub(IRootFolder::class);
        $root->method('getUserFolder')->with('alice')->willReturn($folder);
        $files = $this->getMockBuilder(FilesAccessGuard::class)->disableOriginalConstructor()
            ->onlyMethods(['assertScopeReadable', 'assertVisible', 'clearCache'])->getMock();
        $files->method('assertScopeReadable');
        $files->method('assertVisible');
        $files->method('clearCache');
        $photoAttachment = new MaintenanceCheckPhotoAttachment($access, $native, $root, $files, $states, $journal, static fn (): bool => true);
        $reader = new MaintenanceCheckReader($access, $native);
        $factories = array_fill_keys(array_keys(MaintenanceCheckToolCatalog::definitions()), static fn () => throw new \LogicException('Read factory unused'));
        $factories['maintenancecheck_create_work_order_draft'] = static fn () => new CreateWorkOrderDraft($writer, new MaintenanceCheckDrafts($access, $native));
        $factories['maintenancecheck_set_checklist_result'] = static fn () => new SetChecklistResult($writer, new MaintenanceCheckChecklist($access, $native));
        $factories['maintenancecheck_attach_existing_file_photo'] = static fn () => new AttachExistingFilePhoto($photoAttachment);
        $factories['maintenancecheck_list_work_order_checklist'] = static fn () => new ReadWorkOrderChecklist($reader);
        return new MaintenanceCheckModule($factories, $access);
    }
}

final class WorkOrderDraftFixture {
    public bool $office = true;
    public array $creates = [];
    public array $checklistCalls = [];

    public function canUseApp(string $uid): bool {
        return $uid === 'alice';
    }

    public function isOffice(string $uid): bool {
        return $this->office && $uid === 'alice';
    }

    public function findById(int $id): object {
        return $this;
    }

    public function assertCanExecute(string $uid, object $workOrder): void {
        if ($uid !== 'alice' || $workOrder !== $this) { throw new \RuntimeException('Expected native executor ACL check.'); }
    }

    public function getName(): string {
        return 'Example customer';
    }

    public function create(string $uid, array $data, bool $isOffice): array {
        $this->creates[] = [$uid, $data, $isOffice];
        return $this->get(17, $uid);
    }

    public function get(int $id, string $uid): array {
        return ['id' => $id, 'number' => 'WO-2026-00017', 'status' => 'draft', 'customerId' => 3, 'description' => 'Excluded'];
    }

    public function detail(int $id): array {
        return ['items' => [['code' => 'inspect', 'label' => 'Inspect unit', 'result' => null, 'note' => null, 'visible' => true]], 'assessment' => ['allowed' => false]];
    }

    public function setResult(string $uid, int $workOrderId, string $itemCode, array $body): array {
        $this->checklistCalls[] = [$uid, $workOrderId, $itemCode, $body];
        return ['items' => [['code' => $itemCode, 'result' => $body['result']]], 'assessment' => ['allowed' => false], 'clearedItemCodes' => []];
    }
}
