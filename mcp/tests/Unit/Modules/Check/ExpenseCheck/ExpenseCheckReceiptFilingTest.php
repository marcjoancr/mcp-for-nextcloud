<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\ExpenseCheck;

use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\FileOwnInboxReceipt;
use OCA\Mcp\Modules\Check\ExpenseCheck\Writing\ExpenseCheckReceiptFiling;
use OCA\Mcp\OAuth\ConnectionContext;
use OCA\Mcp\Tests\Support\OperationActors;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\SqliteDatabase;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class ExpenseCheckReceiptFilingTest extends TestCase {
    public function testFilesOnlyOwnedInboxReceiptToExactOwnEditableLineAndReplayNeverRepeats(): void {
        $native = new FilingFixture();
        $writer = $this->build($native);
        $tool = FileOwnInboxReceipt::definition();
        $args = ['receiptId' => 11, 'claimId' => 22, 'lineId' => 33];
        $plan = $writer->preview($tool, $args, 'alice');
        self::assertSame(['id' => 11, 'name' => 'hotel.jpg', 'mime' => 'image/jpeg', 'sizeBytes' => 40, 'etag' => 'etag-1'], $plan['before']['receipt']);
        self::assertArrayNotHasKey('fileId', $plan['before']['receipt']);
        self::assertSame([], $native->fileCalls);

        $approved = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $writer->execute($tool, $approved, 'alice');
        self::assertSame(['id' => 11, 'name' => 'hotel.jpg', 'mime' => 'image/jpeg', 'sizeBytes' => 40, 'claimId' => 22, 'lineId' => 33], $result['receipt']);
        self::assertSame([['alice', 22, 33, 11]], $native->fileCalls);
        $replay = $writer->execute($tool, $approved, 'alice');
        self::assertTrue($replay['operation']['replayed']);
        self::assertSame($result['receipt'], $replay['receipt']);
        self::assertCount(1, $native->fileCalls);
    }

    public function testRejectsForeignReceiptAndIneligibleClaimBeforeMutation(): void {
        $native = new FilingFixture();
        $native->receiptOwner = 'bob';
        $writer = $this->build($native);
        try {
            $writer->preview(FileOwnInboxReceipt::definition(), ['receiptId' => 11, 'claimId' => 22, 'lineId' => 33], 'alice');
            self::fail('A foreign inbox receipt must be invisible.');
        } catch (\RuntimeException $e) {
            self::assertSame('Resource not found in Nextcloud.', $e->getMessage());
        }
        self::assertSame([], $native->fileCalls);

        $native->receiptOwner = 'alice';
        $native->claimStatus = 'submitted';
        try {
            $writer->preview(FileOwnInboxReceipt::definition(), ['receiptId' => 11, 'claimId' => 22, 'lineId' => 33], 'alice');
            self::fail('Submitted claims are not editable by the claimant.');
        } catch (\RuntimeException $e) {
            self::assertSame('Resource not found in Nextcloud.', $e->getMessage());
        }
        self::assertSame([], $native->fileCalls);
    }

    public function testRecoversNativeRowAfterLostConfirmationWithoutRepeatingMove(): void {
        $native = new FilingFixture();
        $native->throwAfterFiling = true;
        $writer = $this->build($native);
        $tool = FileOwnInboxReceipt::definition();
        $args = ['receiptId' => 11, 'claimId' => 22, 'lineId' => 33];
        $plan = $writer->preview($tool, $args, 'alice');
        $approved = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $first = $writer->execute($tool, $approved, 'alice');
        self::assertSame('uncertain', $first['operation']['state']);
        self::assertArrayNotHasKey('receipt', $first);

        $recovered = $writer->execute($tool, $approved, 'alice');
        self::assertTrue($recovered['operation']['replayed']);
        self::assertSame(11, $recovered['receipt']['id']);
        self::assertCount(1, $native->fileCalls);
    }

    private function build(FilingFixture $fixture): ExpenseCheckReceiptFiling {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(ExpenseCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users->method('get')->willReturn($user);
        $native = new ExpenseCheckNativeServices(static fn (): object => $fixture);
        $access = new ExpenseCheckAccess($apps, $users, $native);
        $file = $this->createStub(File::class);
        $file->method('getId')->willReturn(471);
        $file->method('getName')->willReturn('hotel.jpg');
        $file->method('getMimetype')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(40);
        $file->method('getEtag')->willReturn('etag-1');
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
        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        return new ExpenseCheckReceiptFiling($access, $native, $root, $files, $states, $journal, static fn (): bool => true);
    }
}

final class FilingFixture {
    public string $receiptOwner = 'alice';
    public string $claimStatus = 'draft';
    public array $fileCalls = [];
    public bool $throwAfterFiling = false;
    private object $receipt;

    public function __construct() {
        $this->receipt = new FilingEntity(id: 11, inbox: 1, uploadedBy: 'alice', claimId: null, lineId: null, name: 'hotel.jpg', mime: 'image/jpeg', size: 40);
    }

    public function canUseApp(string $uid): bool { return $uid === 'alice'; }
    public function lifecycle(): self { return $this; }
    public function claims(): self { return $this; }
    public function lines(): self { return $this; }
    public function attachments(): self { return $this; }
    public function attachmentService(): self { return $this; }
    public function settings(): self { return $this; }
    public function attachmentMaxMb(): int { return 5; }
    public function loadVisible(int $id, string $uid): object { return new FilingClaim($id, $this->claimStatus, $uid); }
    public function findByClaim(int $claimId): array { return [new FilingLine(33, 22), $this->receipt]; }
    public function findInbox(string $uid): array {
        if ($uid !== $this->receiptOwner) { return []; }
        return [$this->receipt];
    }
    public function fileFromInbox(object $receipt, object $claim, object $line, string $uid): object {
        $this->fileCalls[] = [$uid, $claim->getId(), $line->getId(), $receipt->getId()];
        $receipt->setInbox(0);
        $receipt->setClaimId($claim->getId());
        $receipt->setLineId($line->getId());
        if ($this->throwAfterFiling) { throw new \RuntimeException('simulated lost native acknowledgement'); }
        return $receipt;
    }
}

final class FilingClaim {
    public function __construct(private int $id, private string $status, private string $owner) {}
    public function getId(): int { return $this->id; }
    public function getUserId(): string { return $this->owner; }
    public function getStatus(): string { return $this->status; }
    public function getClaimNo(): string { return 'EC-2026-0022'; }
}

final class FilingLine {
    public function __construct(private int $id, private int $claimId) {}
    public function getId(): int { return $this->id; }
    public function getClaimId(): int { return $this->claimId; }
    public function getLineType(): string { return 'travel'; }
    public function getOccurredOn(): \DateTimeImmutable { return new \DateTimeImmutable('2026-12-01'); }
    public function getAmountMinor(): int { return 1000; }
}

final class FilingEntity {
    public function __construct(private int $id, private int $inbox, private string $uploadedBy, private ?int $claimId, private ?int $lineId, private string $name, private string $mime, private int $size) {}
    public function getId(): int { return $this->id; }
    public function getFileId(): int { return 471; }
    public function getInbox(): int { return $this->inbox; }
    public function setInbox(int $v): void { $this->inbox = $v; }
    public function getUploadedBy(): string { return $this->uploadedBy; }
    public function getClaimId(): ?int { return $this->claimId; }
    public function setClaimId(?int $v): void { $this->claimId = $v; }
    public function getLineId(): ?int { return $this->lineId; }
    public function setLineId(?int $v): void { $this->lineId = $v; }
    public function getName(): string { return $this->name; }
    public function getMime(): string { return $this->mime; }
    public function getSize(): int { return $this->size; }
}
