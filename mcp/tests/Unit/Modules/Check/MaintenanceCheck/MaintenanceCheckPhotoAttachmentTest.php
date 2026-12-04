<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\MaintenanceCheck;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Db\OperationsMapper;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Migration\Version002700Date20261107000000;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Access\MaintenanceCheckAccess;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Tools\AttachExistingFilePhoto;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Writing\MaintenanceCheckPhotoAttachment;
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

final class MaintenanceCheckPhotoAttachmentTest extends TestCase {
    public function testConfirmsAuthorizedPhotoByEtagAndDoesNotRepeatNativeWriteOnReplay(): void {
        $native = new PhotoAttachmentFixture();
        $file = $this->createMock(File::class);
        $file->method('getId')->willReturn(71);
        $file->method('getName')->willReturn('pump.jpg');
        $file->method('getMimetype')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(100);
        $file->method('getEtag')->willReturn('etag-1');
        $file->method('isReadable')->willReturn(true);
        $file->expects(self::once())->method('getContent')->willReturn('JPEG_BYTES');
        $writer = $this->build($native, $file);
        $tool = AttachExistingFilePhoto::definition();
        $arguments = ['workOrderId' => 17, 'fileId' => 71];
        $plan = $writer->preview($tool, $arguments, 'alice');
        self::assertSame(['name' => 'pump.jpg', 'mime' => 'image/jpeg', 'sizeBytes' => 100, 'etag' => 'etag-1'], $plan['before']['file']);
        self::assertArrayNotHasKey('content', $plan);
        self::assertSame([], $native->photoCalls);

        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $result = $writer->execute($tool, $confirmed, 'alice');
        self::assertSame(['id' => 90, 'name' => 'pump.jpg', 'mime' => 'image/jpeg', 'sizeBytes' => 10, 'createdAt' => 100], $result['photo']);
        self::assertSame([['alice', 17, 'JPEG_BYTES', 'pump.jpg']], $native->photoCalls);
        $retry = $writer->execute($tool, $confirmed, 'alice');
        self::assertTrue($retry['operation']['replayed']);
        self::assertCount(1, $native->photoCalls);
    }

    public function testFilesAclAndMimetypeAreEnforcedBeforeReadingOrWriting(): void {
        $native = new PhotoAttachmentFixture();
        $file = $this->createMock(File::class);
        $file->method('getId')->willReturn(71);
        $file->method('getName')->willReturn('notes.txt');
        $file->method('getMimetype')->willReturn('text/plain');
        $file->method('getSize')->willReturn(100);
        $file->method('getEtag')->willReturn('etag-1');
        $file->method('isReadable')->willReturn(true);
        $file->expects(self::never())->method('getContent');
        $writer = $this->build($native, $file);
        try {
            $writer->preview(AttachExistingFilePhoto::definition(), ['workOrderId' => 17, 'fileId' => 71], 'alice');
            self::fail('A non-image must not be readable as an upload candidate.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('JPEG, PNG, or WebP', $e->getMessage());
        }
        self::assertSame([], $native->photoCalls);
    }

    public function testLostNativeAcknowledgementReturnsUncertainAndReplayDoesNotUploadAgain(): void {
        $native = new PhotoAttachmentFixture();
        $native->throwAfterPhoto = true;
        $file = $this->createStub(File::class);
        $file->method('getId')->willReturn(71);
        $file->method('getName')->willReturn('pump.jpg');
        $file->method('getMimetype')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(100);
        $file->method('getEtag')->willReturn('etag-1');
        $file->method('isReadable')->willReturn(true);
        $file->method('getContent')->willReturn('JPEG_BYTES');
        $writer = $this->build($native, $file);
        $tool = AttachExistingFilePhoto::definition();
        $arguments = ['workOrderId' => 17, 'fileId' => 71];
        $plan = $writer->preview($tool, $arguments, 'alice');
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];

        $first = $writer->execute($tool, $confirmed, 'alice');
        self::assertSame('uncertain', $first['operation']['state']);
        $retry = $writer->execute($tool, $confirmed, 'alice');
        self::assertTrue($retry['operation']['replayed']);
        self::assertSame('uncertain', $retry['operation']['state']);
        self::assertCount(1, $native->photoCalls);
    }

    public function testChangedFileEtagReturnsFreshPlanWithoutReadingOrWritingBytes(): void {
        $native = new PhotoAttachmentFixture();
        $file = $this->createMock(File::class);
        $etag = 'etag-1';
        $file->method('getId')->willReturn(71);
        $file->method('getName')->willReturn('pump.jpg');
        $file->method('getMimetype')->willReturn('image/jpeg');
        $file->method('getSize')->willReturn(100);
        $file->method('getEtag')->willReturnCallback(static function () use (&$etag): string { return $etag; });
        $file->method('isReadable')->willReturn(true);
        $file->expects(self::never())->method('getContent');
        $writer = $this->build($native, $file);
        $tool = AttachExistingFilePhoto::definition();
        $arguments = ['workOrderId' => 17, 'fileId' => 71];
        $plan = $writer->preview($tool, $arguments, 'alice');
        $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
        $etag = 'etag-2';
        try {
            $writer->execute($tool, $confirmed, 'alice');
            self::fail('A changed source file requires confirmation of its new state.');
        } catch (PlanChanged $changed) {
            self::assertSame('etag-2', $changed->plan['before']['file']['etag']);
        }
        self::assertSame([], $native->photoCalls);
    }

    private function build(PhotoAttachmentFixture $nativeFixture, File $file): MaintenanceCheckPhotoAttachment {
        $apps = $this->createStub(IAppManager::class);
        $apps->method('isEnabledForUser')->willReturn(true);
        $apps->method('getAppVersion')->willReturn(MaintenanceCheckNativeServices::VERSION);
        $users = $this->createStub(IUserManager::class);
        $user = $this->createStub(IUser::class);
        $user->method('getUID')->willReturn('alice');
        $user->method('isEnabled')->willReturn(true);
        $users->method('get')->willReturn($user);
        $native = new MaintenanceCheckNativeServices(static fn (): object => $nativeFixture);
        $access = new MaintenanceCheckAccess($apps, $users, $native);

        $root = $this->createStub(IRootFolder::class);
        $folder = $this->createStub(Folder::class);
        $folder->method('getById')->with(71)->willReturn([$file]);
        $root->method('getUserFolder')->with('alice')->willReturn($folder);
        $guard = $this->getMockBuilder(FilesAccessGuard::class)->disableOriginalConstructor()
            ->onlyMethods(['assertScopeReadable', 'assertVisible', 'clearCache'])->getMock();
        $guard->expects(self::atLeastOnce())->method('assertScopeReadable');
        $guard->expects(self::atLeastOnce())->method('assertVisible')->with($file);
        $guard->method('clearCache');

        $db = (new SqliteDatabase($this, [new Version002700Date20261107000000()]))->connection();
        $clock = $this->createStub(ITimeFactory::class);
        $clock->method('getTime')->willReturn(1000);
        $states = new PlanState((new InMemoryConfig())->mock($this));
        $journal = new OperationJournal(new OperationsMapper($db), $states, new ConnectionContext(), $clock, new OperationActors());
        return new MaintenanceCheckPhotoAttachment($access, $native, $root, $guard, $states, $journal, static fn (): bool => true);
    }
}

final class PhotoAttachmentFixture {
    public array $photoCalls = [];
    public bool $throwAfterPhoto = false;
    public function canUseApp(string $uid): bool { return $uid === 'alice'; }
    public function workOrders(): self { return $this; }
    public function evidence(): self { return $this; }
    public function get(int $id, string $uid): array { return ['id' => $id, 'number' => 'WO-17', 'status' => 'in_progress']; }
    public function addPhoto(string $uid, int $id, string $bytes, string $name): array {
        $this->photoCalls[] = [$uid, $id, $bytes, $name];
        if ($this->throwAfterPhoto) { throw new \RuntimeException('simulated lost native acknowledgement'); }
        return ['id' => 90, 'fileName' => 'opaque-private.jpg', 'originalName' => $name, 'name' => $name, 'mime' => 'image/jpeg', 'sizeBytes' => strlen($bytes), 'createdAt' => 100, 'createdBy' => $uid];
    }
}
