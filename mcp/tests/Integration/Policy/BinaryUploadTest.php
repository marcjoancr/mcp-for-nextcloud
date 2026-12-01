<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Integration\Policy;

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Platform\FileAccess\Locks\GuardedRenameView;
use OCA\Mcp\Tests\Integration\Fixtures;
use OCA\Mcp\Tests\Integration\OAuth\OAuthAccountTestCase;
use OCA\Mcp\Tests\Integration\Support\{LoginFactory, McpClient, ToolPermissionFixture, ToolReply};
use OCP\Files\{File, Folder, IRootFolder, NotPermittedException};
use OCP\Files\Storage\ILockingStorage;
use OCP\IConfig;
use OCP\Lock\{ILockingProvider, LockedException};
use OCP\Server;

final class BinaryUploadTest extends OAuthAccountTestCase {
    private const TOOLS = ['files_mkdir', 'files_upload_binary', 'files_upload_init', 'files_upload_chunk', 'files_upload_status', 'files_upload_complete', 'files_upload_abort'];
    private const CHUNK = 262144;

    private Folder $folder;
    private McpClient $mcp;
    private array $permissions;

    protected function setUp(): void {
        parent::setUp();
        Server::get(GrantPolicy::class)->setConnected($this->uid, true);
        $this->permissions = ToolPermissionFixture::capture([$this->uid], self::TOOLS);
        ToolPermissionFixture::assign($this->uid, array_fill_keys(self::TOOLS, 'allow'));
        $this->mcp = new McpClient(LoginFactory::basic($this->uid));
        $this->folder = Server::get(IRootFolder::class)->getUserFolder($this->uid)->newFolder('binary-upload-' . bin2hex(random_bytes(6)));
    }

    protected function tearDown(): void {
        if (isset($this->folder)) {
            $this->folder->delete();
        }
        if (isset($this->permissions)) {
            ToolPermissionFixture::restore($this->permissions);
        }
        parent::tearDown();
    }

    public function testInlineUploadVerifiesArbitraryBinaryAndKeepsItsReceiptOnRetry(): void {
        foreach ([
            'marca.png' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a0IgAAAAASUVORK5CYII=', true),
            'marca.pdf' => "%PDF-1.7\n%\xff\0",
            'marca.eps' => "%!PS-Adobe-3.0 EPSF-3.0\n%\xff\0",
            'marca.zip' => "PK\x05\x06" . str_repeat("\0", 18),
            'vacío.zip' => '',
        ] as $name => $bytes) {
            $tool = 'files_upload_binary';
            $meta = $this->metadata($name, $bytes);
            $plan = $this->mcp->tool($tool, $meta);
            self::assertTrue($plan->ok(), $plan->describe());
            self::assertFalse($this->folder->nodeExists($name));
            $args = $meta + ['plan_state' => $plan->structured()['plan_state'], 'content_base64' => base64_encode($bytes)];
            $receipt = $this->ok($this->mcp->write($tool, $args));
            self::assertSame('completed', $receipt['status']);
            self::assertSame($bytes, $this->folder->get($name)->getContent());
            self::assertSame($receipt, $this->ok($this->mcp->write($tool, $args)));
        }
    }

    public function testChunksResumeAndAConcurrentDestinationIsNeverOverwritten(): void {
        $bytes = str_repeat("\xfe", self::CHUNK) . "PK\0\xff";
        $name = 'recursos.zip';
        $id = $this->init($name, $bytes);
        $args = ['upload_id' => $id];
        $first = $args + ['offset' => 0, 'content_base64' => base64_encode(substr($bytes, 0, self::CHUNK))];
        $tail = $args + ['offset' => self::CHUNK, 'content_base64' => base64_encode(substr($bytes, self::CHUNK))];
        self::assertSame('offset_conflict', $this->mcp->write('files_upload_chunk', $tail)->structured()['code']);
        self::assertSame(self::CHUNK, $this->ok($this->mcp->write('files_upload_chunk', $first))['nextOffset']);
        self::assertSame(self::CHUNK, $this->ok($this->mcp->write('files_upload_chunk', $first))['nextOffset']);
        $resumed = new McpClient(LoginFactory::basic($this->uid));
        self::assertSame(self::CHUNK, $this->ok($resumed->tool('files_upload_status', $args))['nextOffset']);
        self::assertSame('upload_incomplete', $resumed->write('files_upload_complete', $args)->structured()['code']);
        self::assertSame(strlen($bytes), $this->ok($resumed->write('files_upload_chunk', $tail))['nextOffset']);
        self::assertFalse($this->folder->nodeExists($name));
        $this->folder->newFile($name, 'preserve');
        self::assertSame('file_exists', $resumed->write('files_upload_complete', $args)->structured()['code']);
        self::assertSame('preserve', $this->folder->get($name)->getContent());
        $this->folder->get($name)->delete();
        $receipt = $this->ok($resumed->write('files_upload_complete', $args));
        self::assertSame('completed', $receipt['status']);
        self::assertSame($bytes, $this->folder->get($name)->getContent());
        self::assertSame($receipt, $this->ok($resumed->write('files_upload_complete', $args)));
    }

    public function testRedisRenameChecksBothLockedPathsAndPreservesAnUnindexedDestination(): void {
        $config = Server::get(IConfig::class);
        if ($config->getSystemValueString('memcache.locking') !== '\OC\Memcache\Redis'
            || !str_starts_with($config->getSystemValueString('version'), '35.0.')) {
            self::markTestSkipped('Requires the Nextcloud 35 Redis locking profile.');
        }

        $root = Server::get(IRootFolder::class);
        $stage = $this->folder->newFile('stage.zip', "PK\0\xff");
        self::assertInstanceOf(File::class, $stage);
        $storage = $this->folder->getStorage();
        self::assertInstanceOf(ILockingStorage::class, $storage);
        $target = $this->folder->getPath() . '/native.zip';
        $internal = $this->folder->getInternalPath() . '/native.zip';
        $provider = Server::get(ILockingProvider::class);
        self::assertFalse($storage->getCache()->inCache($internal));
        self::assertSame(8, $storage->file_put_contents($internal, 'preserve'));
        self::assertFalse($storage->getCache()->inCache($internal));

        $checked = false;
        try {
            try {
                GuardedRenameView::moveFile($root, $stage, $target, function () use ($storage, $stage, $internal, $provider, &$checked): void {
                    foreach ([$stage->getInternalPath(), $internal] as $path) {
                        try {
                            $storage->acquireLock($path, ILockingProvider::LOCK_EXCLUSIVE, $provider);
                            $storage->releaseLock($path, ILockingProvider::LOCK_EXCLUSIVE, $provider);
                            self::fail('A native writer acquired an exclusive lock during verification.');
                        } catch (LockedException) {
                            self::assertTrue($storage->file_exists($path));
                        }
                    }
                    $checked = true;
                });
                self::fail('An unindexed destination was overwritten.');
            } catch (NotPermittedException) {
                self::assertTrue($checked);
                self::assertSame('preserve', $storage->file_get_contents($internal));
                self::assertSame("PK\0\xff", $stage->getContent());
            }
        } finally {
            $storage->unlink($internal);
        }

        $file = GuardedRenameView::moveFile($root, $stage, $target, static function (): void {});
        self::assertInstanceOf(File::class, $file);
        self::assertSame("PK\0\xff", $file->getContent());
    }

    public function testCancellationDiscardsTransferAndPreventsPublication(): void {
        $name = 'cancelado.zip';
        $id = $this->init($name, "\0binary");
        $args = ['upload_id' => $id];
        $this->ok($this->mcp->write('files_upload_chunk', $args + ['offset' => 0, 'content_base64' => base64_encode("\0binary")]));
        self::assertSame('aborted', $this->ok($this->mcp->write('files_upload_abort', $args))['status']);
        self::assertSame('upload_aborted', $this->mcp->write('files_upload_complete', $args)->structured()['code']);
        self::assertFalse($this->folder->nodeExists($name));
    }

    public function testSessionIsBoundToItsConnectionAndRechecksPermissions(): void {
        $id = $this->init('autorizado.zip', 'binary');
        $arguments = ['upload_id' => $id];
        $other = new McpClient(LoginFactory::bearer($this->uid));
        self::assertSame('upload_not_found', $other->tool('files_upload_status', $arguments)->structured()['code']);

        $this->ok($this->mcp->write('files_upload_chunk', $arguments + ['offset' => 0, 'content_base64' => base64_encode('binary')]));
        ToolPermissionFixture::assign($this->uid, ['files_upload_complete' => 'deny']);
        self::assertFalse($this->mcp->write('files_upload_complete', $arguments)->ok());
        self::assertFalse($this->folder->nodeExists('autorizado.zip'));
    }

    public function testSharedFolderRequiresConfirmationAndPreservesTheNestedName(): void {
        $parent = Server::get(IRootFolder::class)->getUserFolder(Fixtures::BOB);
        $owned = $parent->newFolder('binary-share-' . bin2hex(random_bytes(6)));
        $manager = Server::get(\OCP\Share\IManager::class);
        $share = $manager->newShare()->setNode($owned)->setShareType(\OCP\Share\IShare::TYPE_USER)
            ->setSharedWith($this->uid)->setSharedBy(Fixtures::BOB)->setPermissions(\OCP\Constants::PERMISSION_ALL);
        $share = $manager->createShare($share);
        try {
            $nested = $owned->newFolder('Recursos de marca');
            $bytes = "PK\x05\x06" . str_repeat("\0", 18);
            $metadata = [
                'path' => '/' . ltrim($share->getTarget(), '/') . '/Recursos de marca/accés.zip',
                'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            ];
            $plan = $this->ok($this->mcp->tool('files_upload_binary', $metadata));
            self::assertTrue($plan['requiresSharedConfirmation']);
            $confirmed = $metadata + ['plan_state' => $plan['plan_state'], 'content_base64' => base64_encode($bytes)];
            self::assertTrue($this->ok($this->mcp->write('files_upload_binary', $confirmed))['requiresSharedConfirmation']);
            self::assertFalse($nested->nodeExists('accés.zip'));
            self::assertSame('completed', $this->ok($this->mcp->write('files_upload_binary', $confirmed + ['confirm_shared' => true]))['status']);
            self::assertSame($bytes, $nested->get('accés.zip')->getContent());
        } finally {
            $manager->deleteShare($share);
            $owned->delete();
        }
    }

    public function testExpiredTransferIsRefusedAndItsStagingIsReclaimed(): void {
        $upload = $this->init('caducado.zip', 'staged');
        $arguments = ['upload_id' => $upload];
        $this->ok($this->mcp->write('files_upload_chunk', $arguments + ['offset' => 0, 'content_base64' => base64_encode('staged')]));
        $spool = Server::get(\OCA\Mcp\Modules\Files\Upload\UploadSpool::class);
        $folder = $spool->find($upload);
        self::assertNotNull($folder);
        $manifest = $spool->read($folder, 'manifest');
        $manifest['expiresAt'] = 1;
        $folder->getFile('manifest')->putContent(json_encode($manifest, JSON_THROW_ON_ERROR));

        self::assertSame('upload_expired', $this->mcp->tool('files_upload_status', $arguments)->structured()['code']);
        $spool->expireTransfers(Server::get(\OCA\Mcp\Modules\Files\Upload\UploadDestination::class));
        self::assertSame('upload_not_found', $this->mcp->tool('files_upload_status', $arguments)->structured()['code']);
        self::assertFalse($this->folder->nodeExists('caducado.zip'));
    }

    public function testBulkUploadPreservesNinetyTwoPathsAndContents(): void {
        $base = '/' . $this->folder->getName();
        foreach (['Recursos de marca/Imatges', 'Recursos de marca/Impresión', 'Recursos de marca/Paquets'] as $directory) {
            $reply = $this->mcp->write('files_mkdir', ['path' => $base . '/' . $directory]);
            self::assertTrue($reply->ok(), $reply->describe());
        }

        $directories = ['Imatges', 'Impresión', 'Paquets'];
        $extensions = ['png', 'eps', 'zip'];
        for ($i = 1; $i <= 92; $i++) {
            $type = $i % count($directories);
            $relative = sprintf('Recursos de marca/%s/Accés %03d.%s', $directories[$type], $i, $extensions[$type]);
            $bytes = "asset\0" . pack('n', $i) . "\xff";
            $metadata = $this->metadata($relative, $bytes);
            $plan = $this->ok($this->mcp->tool('files_upload_binary', $metadata));
            $result = $this->ok($this->mcp->write('files_upload_binary', $metadata + [
                'plan_state' => $plan['plan_state'], 'content_base64' => base64_encode($bytes),
            ]));
            self::assertSame($base . '/' . $relative, $result['file']['path']);
            self::assertSame($bytes, $this->folder->get($relative)->getContent());
        }
    }

    private function init(string $name, string $bytes): string {
        $meta = $this->metadata($name, $bytes);
        $plan = $this->ok($this->mcp->tool('files_upload_init', $meta));
        return $this->ok($this->mcp->write('files_upload_init', $meta + ['plan_state' => $plan['plan_state']]))['uploadId'];
    }

    private function metadata(string $name, string $bytes): array {
        return ['path' => '/' . $this->folder->getName() . '/' . $name,
            'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes), 'request_id' => bin2hex(random_bytes(12))];
    }

    private function ok(ToolReply $reply): array {
        self::assertTrue($reply->ok(), $reply->describe());
        return $reply->structured();
    }
}
