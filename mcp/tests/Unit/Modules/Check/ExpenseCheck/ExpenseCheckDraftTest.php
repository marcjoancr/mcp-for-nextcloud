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
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\FileOwnInboxReceipt;
use OCA\Mcp\Modules\Check\ExpenseCheck\Writing\ExpenseCheckDrafts;
use OCA\Mcp\Modules\Check\ExpenseCheck\Writing\ExpenseCheckReceiptFiling;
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

final class ExpenseCheckDraftTest extends TestCase {
    use AssertsReadablePlans;

    public function testTheActorCanConfirmOneDraftAndMustStillOwnItToReplay(): void {
        $service = new ExpenseDraftNativeFixture();
        $module = $this->build($service);
        $tool = 'expensecheck_create_own_expense_draft';
        $arguments = ['title' => ' Parking ', 'currency' => 'EUR'];
        $plan = $module->call($tool, $arguments, 'alice')['structuredContent'];
        $receiptPlan = $module->call('expensecheck_file_own_inbox_receipt', ['receiptId' => 11, 'claimId' => 22, 'lineId' => 33], 'alice')['structuredContent'];
        $this->assertEveryWriteToolHasAReadablePlan($module, [$tool => $plan, 'expensecheck_file_own_inbox_receipt' => $receiptPlan]);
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
        $file = $this->createStub(File::class);
        $file->method('getId')->willReturn(471);
        $file->method('getName')->willReturn('receipt.jpg');
        $file->method('getMimetype')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(40);
        $file->method('getEtag')->willReturn('receipt-etag');
        $file->method('isReadable')->willReturn(true);
        $folder = $this->createStub(Folder::class);
        $folder->method('getById')->with(471)->willReturn([$file]);
        $root = $this->createStub(IRootFolder::class);
        $root->method('getUserFolder')->with('alice')->willReturn($folder);
        $files = $this->getMockBuilder(FilesAccessGuard::class)->disableOriginalConstructor()
            ->onlyMethods(['assertScopeReadable', 'assertVisible', 'clearCache'])->getMock();
        $files->method('assertScopeReadable');
        $files->method('assertVisible');
        $files->method('clearCache');
        $filing = new ExpenseCheckReceiptFiling($access, $native, $root, $files, $states, $journal, static fn (): bool => true);
        $factories = array_fill_keys(array_keys(ExpenseCheckToolCatalog::definitions()), static fn () => throw new \LogicException('Read factory unused'));
        $factories['expensecheck_create_own_expense_draft'] = static fn () => new CreateOwnExpenseDraft($writer, new ExpenseCheckDrafts($access, $native));
        $factories['expensecheck_file_own_inbox_receipt'] = static fn () => new FileOwnInboxReceipt($filing);
        return new ExpenseCheckModule($factories, $access);
    }
}

final class ExpenseDraftNativeFixture {
    public string $claimOwner = 'alice';
    public array $creates = [];
    private object $receipt;

    public function __construct() {
        $this->receipt = new ExpenseDraftReceipt();
    }

    public function canUseApp(string $uid): bool {
        return $uid === 'alice';
    }

    public function lifecycle(): self { return $this; }
    public function lines(): self { return $this; }
    public function attachments(): self { return $this; }
    public function settings(): self { return $this; }
    public function attachmentService(): self { return $this; }
    public function loadVisible(int $id, string $uid): object { return new ExpenseDraftClaim($id, $this->claimOwner); }
    public function findByClaim(int $claimId): array { return [new ExpenseDraftLine()]; }
    public function findInbox(string $uid): array { return $uid === 'alice' ? [$this->receipt] : []; }
    public function attachmentMaxMb(): int { return 5; }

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

final class ExpenseDraftClaim {
    public function __construct(private int $id, private string $owner) {}
    public function getId(): int { return $this->id; }
    public function getUserId(): string { return $this->owner; }
    public function getStatus(): string { return 'draft'; }
    public function getClaimNo(): string { return 'EXP-2026-00022'; }
    public function getCurrency(): string { return 'EUR'; }
}

final class ExpenseDraftLine {
    public function getId(): int { return 33; }
    public function getClaimId(): int { return 22; }
    public function getLineType(): string { return 'travel'; }
    public function getOccurredOn(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-01'); }
    public function getAmountMinor(): int { return 1000; }
}

final class ExpenseDraftReceipt {
    private int $inbox = 1;
    public function getId(): int { return 11; }
    public function getFileId(): int { return 471; }
    public function getInbox(): int { return $this->inbox; }
    public function getUploadedBy(): string { return 'alice'; }
    public function getClaimId(): ?int { return null; }
    public function getLineId(): ?int { return null; }
    public function getName(): string { return 'receipt.jpg'; }
    public function getMime(): string { return 'image/jpeg'; }
    public function getSize(): int { return 40; }
}
