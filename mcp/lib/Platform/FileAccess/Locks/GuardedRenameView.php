<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Platform\FileAccess\Locks;

use OC\Files\Node\File as NativeFile;
use OC\Files\View;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotPermittedException;
use OCP\Files\Storage\ILockingStorage;
use OCP\Lock\ILockingProvider;

/** Puts a one-rename check inside Nextcloud 35's normal permission, lock, hook and cache handling. */
final class GuardedRenameView extends View {
    private bool $sourceExclusive = false;

    private function __construct(private string $source, private string $target, private \Closure $verify) {
        parent::__construct();
    }

    /** @param \Closure(): void $verify checks the fresh source identity, contents and destination policy */
    public static function moveFile(IRootFolder $roots, File $stage, string $target, \Closure $verify): Node {
        if (!$stage instanceof NativeFile) {
            throw new NotPermittedException();
        }
        $source = $stage->getPath();
        $view = new self($source, $target, $verify);
        return (new NativeFile($roots, $view, $source, $stage->getFileInfo()))->move($target);
    }

    public function changeLock($path, $type, $lockMountPoint = false) {
        if ($type === ILockingProvider::LOCK_EXCLUSIVE) {
            if (!$lockMountPoint || ($path !== $this->source && $path !== $this->target)) {
                throw new NotPermittedException();
            }
            if ($path === $this->source) {
                // View::rename has locked both paths in shared mode. Verify here, after the pre-rename
                // hooks and before promotion. Other native writers need an exclusive lock on either path.
                $mount = $this->getMount($this->source);
                $storage = $mount->getStorage();
                if ($mount !== $this->getMount($this->target) || !$storage instanceof ILockingStorage
                    || !$storage->instanceOfStorage(ILockingStorage::class)) {
                    throw new NotPermittedException();
                }
                ($this->verify)();
                // A file may also exist on storage without a corresponding Nextcloud cache entry.
                if ($storage->file_exists($mount->getInternalPath($this->target))) {
                    throw new NotPermittedException();
                }
            } elseif (!$this->sourceExclusive) {
                throw new NotPermittedException();
            }
            if (!parent::changeLock($path, $type, $lockMountPoint)) {
                throw new NotPermittedException();
            }
            $this->sourceExclusive = true;
            return true;
        }
        return parent::changeLock($path, $type, $lockMountPoint);
    }
}
