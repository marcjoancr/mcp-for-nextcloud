<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Upload;

use OCA\Mcp\Access\BackupPolicy\BackupLocation;
use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Modules\Files\Creation\CreationMessages;
use OCA\Mcp\Modules\Files\Creation\FileCreation;
use OCA\Mcp\Modules\Files\Creation\FileExists;
use OCA\Mcp\Modules\Files\Creation\IncomingFileCreation;
use OCA\Mcp\Modules\Files\Editing\BackupWriteBoundary;
use OCA\Mcp\Platform\FileAccess\Locks\GuardedRenameView;
use OCA\Mcp\Platform\FileAccess\Nodes\NodeAccess;
use OCA\Mcp\Platform\FileAccess\Policy\FileTypeGuard;
use OCA\Mcp\Platform\FileAccess\Sharing\SharedWriteGuard;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Storage\ILockingStorage;
use OCP\Lock\ILockingProvider;

/** Publishes fully verified bytes by renaming within the destination mount. */
final class UploadDestination {
    public function __construct(
        private IRootFolder $roots,
        private IncomingFileCreation $incoming,
        private FileCreation $creation,
        private SharedWriteGuard $sharing,
        private FilesAccessGuard $visibility,
        private FileTypeGuard $fileTypes,
        private BackupLocation $backups,
        private ILockingProvider $locks,
    ) {}

    public function preview(string $user, string $path, int $size): array {
        return $this->incoming->preview($user, $path, $size, binary: true);
    }

    /**
     * @param resource $stream verified, rewound input
     * @param callable(array{fileId:int,name:string,etag:string}):void $remember persist the staging identity before the rename
     * @param callable():void $forget erase the attempt only when its unpublished staging node was safely removed
     */
    public function publish(array $manifest, mixed $stream, callable $remember, callable $forget): array {
        $user = $manifest['user'];
        $root = $this->roots->getUserFolder($user);
        $target = $this->creation->target($root, $manifest['path'], binary: true);
        $folder = $target['folder'];
        $this->assertApprovedFolder($manifest, $folder);
        $storage = $folder->getStorage();
        if (!$storage instanceof ILockingStorage) {
            throw new UploadFailure('storage_unsupported', 'This destination does not support locked publication.');
        }

        $extension = pathinfo($target['name'], PATHINFO_EXTENSION);
        $temporary = '.mcp-upload-' . bin2hex(random_bytes(16)) . ($extension === '' ? '' : '.' . substr($extension, 0, 100));
        $stage = $this->fileTypes->writeName($target['name'], fn () => BackupWriteBoundary::writeNode(
            $folder, $this->backups, fn () => NodeAccess::mutate(fn () => $folder->newFile($temporary, $stream), $this->visibility), $target['name'],
        ));
        $attempt = ['fileId' => (int)$stage->getId(), 'name' => $temporary, 'etag' => (string)$stage->getEtag()];
        $published = false;
        try {
            $remember($attempt);
            $path = rtrim($folder->getPath(), '/') . '/' . $target['name'];
            $checkSource = function () use ($stage, $folder, $attempt, $manifest): void {
                $current = NodeAccess::requireFile($folder->get($attempt['name']));
                if ($current->getId() !== $stage->getId() || $current->getEtag() !== $attempt['etag'] || !$this->verified($current, $manifest)) {
                    throw new UploadFailure('staged_write_mismatch', 'Nextcloud did not preserve the staged bytes. Retry completion.');
                }
            };
            $checkTarget = function () use ($root, $target, $manifest, $folder, $storage): void {
                $this->visibility->clearCache();
                $current = $this->creation->target($root, $target['path'], binary: true);
                $this->assertApprovedFolder($manifest, $current['folder']);
                if ($current['folder']->getId() !== $folder->getId() || $current['folder']->getStorage()->getId() !== $storage->getId()) {
                    throw new UploadFailure('destination_changed', 'The destination changed. Authorize a new upload.');
                }
            };
            if ($target['redisLocking']) {
                $move = fn () => GuardedRenameView::moveFile($this->roots, $stage, $path, function () use ($checkSource, $checkTarget): void {
                    $checkSource();
                    $checkTarget();
                });
            } else {
                $this->holdCachedSharedLock($storage, $stage->getInternalPath());
                $checkSource();
                $internal = ltrim($folder->getInternalPath() . '/' . $target['name'], '/');
                $this->holdCachedSharedLock($storage, $internal);
                $checkTarget();
                $move = fn () => $stage->move($path);
            }

            $file = $this->fileTypes->writeName($target['name'], fn () => BackupWriteBoundary::writeNode(
                $folder, $this->backups, fn () => NodeAccess::requireFile(NodeAccess::mutate($move, $this->visibility)), $target['name'],
            ));
            $published = true;
            return $this->creation->receipt($target, $file, $user);
        } finally {
            if (!$published && $this->discardStage($folder, $attempt)) {
                $forget();
            }
        }
    }

    /**
     * FileCreation::target() admits only the web DB provider. It retains a shared lock in the database
     * after releasing the request-local lock. Other requests cannot promote that shared lock during
     * verification and the collision check. Native rename can reacquire it once and promote it.
     */
    private function holdCachedSharedLock(ILockingStorage $storage, string $path): void {
        $storage->acquireLock($path, ILockingProvider::LOCK_SHARED, $this->locks);
        $storage->releaseLock($path, ILockingProvider::LOCK_SHARED, $this->locks);
    }

    public function assertAvailable(array $manifest, bool $checkFile = false): void {
        $folder = $this->approvedParent($manifest);
        $this->assertApprovedFolder($manifest, $folder);
        $name = basename($manifest['path']);
        if ($checkFile && $folder->nodeExists($name)) {
            $this->visibility->assertVisible($folder->get($name));
        }
    }

    private function approvedParent(array $manifest): Folder {
        $folder = NodeAccess::get($this->roots->getUserFolder($manifest['user']), dirname($manifest['path']), $this->visibility);
        if (!$folder instanceof Folder) {
            throw new UploadFailure('destination_changed', 'The destination changed. Authorize a new upload.');
        }
        return $folder;
    }

    /** Recover the exact node after a lost response or interruption between rename and receipt storage. */
    public function recover(array $manifest, array $attempt): ?array {
        $path = $manifest['path'];
        $folder = $this->approvedParent($manifest);
        $this->assertApprovedFolder($manifest, $folder);
        $name = basename($path);
        if (!$folder->nodeExists($name)) {
            if (!$this->discardStage($folder, $attempt)) {
                throw new UploadFailure('publication_uncertain', 'The prior publication cannot be verified. Check the destination before starting a new upload.');
            }
            return null;
        }
        $file = NodeAccess::requireFile($folder->get($name));
        $this->visibility->assertVisible($file);
        if ((int)$file->getId() !== $attempt['fileId'] || !$this->verified($file, $manifest)) {
            throw new FileExists(CreationMessages::fileExists());
        }
        return $this->creation->receipt(['path' => $path, 'name' => $name, 'folder' => $folder, 'folderPath' => dirname($path)], $file, $manifest['user']);
    }

    /** Reclaim staging without touching a different or subsequently modified node. */
    public function cleanStaging(array $manifest, array $attempt): void {
        try {
            $root = $this->roots->getUserFolder($manifest['user']);
            $parent = dirname($manifest['path']);
            $folder = $parent === '/' ? $root : $root->get(ltrim($parent, '/'));
        } catch (\OCP\Files\NotFoundException) {
            return;
        }
        if (!$folder instanceof Folder || (int)$folder->getId() !== $manifest['folderId']) {
            return;
        }
        $this->discardStage($folder, $attempt);
    }

    private function discardStage(Folder $folder, array $attempt): bool {
        if (!$folder->nodeExists($attempt['name'])) {
            return false;
        }
        $node = $folder->get($attempt['name']);
        if ((int)$node->getId() !== $attempt['fileId'] || (string)$node->getEtag() !== $attempt['etag']) {
            return false;
        }
        NodeAccess::mutate(fn () => $node->delete(), $this->visibility);
        return true;
    }

    private function assertApprovedFolder(array $manifest, Folder $folder): void {
        FileCreation::assertCreatable($folder);
        $shared = $this->sharing->guard($folder, $manifest['user'], $manifest['path'], false);
        if ((int)$folder->getId() !== $manifest['folderId'] || $shared !== $manifest['shared']) {
            throw new UploadFailure('destination_changed', 'The destination or sharing changed. Authorize a new upload.');
        }
    }

    private function verified(File $file, array $manifest): bool {
        if ((int)$file->getSize() !== $manifest['size']) {
            return false;
        }
        $input = $file->fopen('r');
        if (!is_resource($input)) {
            return false;
        }
        try {
            $digest = hash_init('sha256');
            return hash_update_stream($digest, $input, $manifest['size'] + 1) === $manifest['size']
                && hash_equals($manifest['digest'], hash_final($digest));
        } finally {
            fclose($input);
        }
    }
}
