<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Upload;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IAppData;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

final class UploadSpool {
    public const TTL = 3600;
    private const PREFIX = 'mcp-upload-';
    private const MAX_ACTIVE_PER_USER = 8;
    private const MAX_RESERVED_BYTES = 1073741824;
    private const MAX_RECORDS = 2048;

    public function __construct(
        private IAppData $data,
        private ILockingProvider $locks,
        private ITimeFactory $clock,
    ) {}

    /** @param array<string,mixed> $record */
    public function reserve(string $id, array $record): void {
        $this->locked('reserve', function () use ($id, $record): void {
            $count = $active = $reserved = 0;
            foreach ($this->data->getDirectoryListing() as $folder) {
                if (!str_starts_with($folder->getName(), self::PREFIX)) {
                    continue;
                }
                $count++;
                $other = $this->read($folder, 'manifest');
                if ($other === null || $folder->fileExists('receipt') || $folder->fileExists('aborted')) {
                    continue;
                }
                $active += (int)($other['user'] === $record['user']);
                $reserved += $other['size'];
            }
            if ($count >= self::MAX_RECORDS || $active >= self::MAX_ACTIVE_PER_USER
                || $reserved + $record['size'] > self::MAX_RESERVED_BYTES) {
                throw new UploadFailure('spool_full', 'Upload capacity is busy. Finish or cancel an existing transfer and retry.');
            }
            // The global lock covers admission and the session lock covers every change to this folder.
            $folder = $this->data->newFolder(self::PREFIX . $id);
            $this->record($folder, 'manifest', $record + ['expiresAt' => $this->clock->getTime() + self::TTL]);
        });
    }

    public function find(string $id): ?ISimpleFolder {
        try {
            return $this->data->getFolder(self::PREFIX . $id);
        } catch (NotFoundException) {
            return null;
        }
    }

    /** @return array<string,mixed>|null */
    public function read(ISimpleFolder $folder, string $name): ?array {
        try {
            return json_decode($folder->getFile($name)->getContent(), true, 16, JSON_THROW_ON_ERROR);
        } catch (NotFoundException) {
            return null;
        }
    }

    /** @param array<string,mixed> $value */
    public function record(ISimpleFolder $folder, string $name, array $value): void {
        $this->store($folder, $name, json_encode($value, JSON_THROW_ON_ERROR));
    }

    public function store(ISimpleFolder $folder, string $name, string $bytes): void {
        try {
            $file = $folder->newFile($name, $bytes);
            if ($file->getContent() === $bytes) {
                return;
            }
        } catch (\Throwable) {
            // Recover from a storage exception that happened before or after creating the entry.
            try {
                if ($folder->getFile($name)->getContent() === $bytes) {
                    return;
                }
            } catch (\Throwable) {
            }
        }
        if ($folder->fileExists($name)) {
            $folder->getFile($name)->delete();
        }
        throw new UploadFailure('spool_write_failed', 'The staging write failed. Retry this operation.');
    }

    public function discardUninitialized(ISimpleFolder $folder): void {
        if (!$folder->fileExists('manifest')) {
            $folder->delete();
        }
    }

    public function forgetAttempt(ISimpleFolder $folder): void {
        if ($folder->fileExists('publish-attempt')) {
            $folder->getFile('publish-attempt')->delete();
        }
    }

    public function clearParts(ISimpleFolder $folder): void {
        foreach ($folder->getDirectoryListing() as $file) {
            if (str_starts_with($file->getName(), 'part-')) {
                $file->delete();
            }
        }
    }

    public function expired(ISimpleFolder $folder, ?array $manifest): bool {
        if ($manifest !== null) {
            return $manifest['expiresAt'] <= $this->clock->getTime();
        }
        // A live init holds the session lock when creating the directory and manifest.
        return !$folder->fileExists('manifest');
    }

    /**
     * @template T
     * @param callable():T $work
     * @return T
     */
    public function locked(string $id, callable $work): mixed {
        $key = hash('sha256', 'mcp-binary-upload/' . $id);
        try {
            $this->locks->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE);
        } catch (LockedException) {
            throw new UploadFailure('upload_busy', 'The upload is busy. Retry this operation.');
        }
        try {
            return $work();
        } finally {
            $this->locks->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
        }
    }

    public function expireTransfers(UploadDestination $destination): void {
        $deleted = 0;
        foreach ($this->data->getDirectoryListing() as $folder) {
            $name = $folder->getName();
            if (!str_starts_with($name, self::PREFIX)) {
                continue;
            }
            $id = substr($name, strlen(self::PREFIX));
            try {
                $deleted += $this->locked($id, function () use ($id, $destination): int {
                    $folder = $this->find($id);
                    $manifest = $folder === null ? null : $this->read($folder, 'manifest');
                    if ($folder === null || !$this->expired($folder, $manifest)) {
                        return 0;
                    }
                    $attempt = $this->read($folder, 'publish-attempt');
                    if ($manifest !== null && $attempt !== null) {
                        $destination->cleanStaging($manifest, $attempt);
                    }
                    $folder->delete();
                    return 1;
                });
            } catch (\Throwable) {
                // A busy or unavailable transfer remains available for the next expiry pass.
            }
            if ($deleted >= 32) {
                break;
            }
        }
    }
}
