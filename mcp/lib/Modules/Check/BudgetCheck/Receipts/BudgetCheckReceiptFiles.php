<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Receipts;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCP\Files\File;
use OCP\Files\ForbiddenException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IURLGenerator;

/** Resolves only files still visible through the caller's own Nextcloud mounts. */
final class BudgetCheckReceiptFiles {
    public function __construct(private IRootFolder $root, private FilesAccessGuard $guard, private IURLGenerator $urls) {}

    public function refreshScope(): void {
        $this->guard->clearCache(true);
        $this->guard->assertScopeReadable();
    }

    public function find(string $uid, int $id): ?array {
        try {
            $home = $this->root->getUserFolder($uid);
            foreach ($home->getById($id) as $node) {
                if (!$node instanceof File || $node->getId() !== $id || !$this->guard->isVisible($node) || !$node->isReadable()) {
                    continue;
                }
                $path = $home->getRelativePath($node->getPath());
                if ($path === null || $path === '') {
                    continue;
                }
                return [
                    'fileId' => $id,
                    'name' => $node->getName(),
                    'path' => $path,
                    'url' => $this->urls->linkToRouteAbsolute('files.View.showFile', ['fileid' => $id]),
                    'etag' => $node->getEtag(),
                ];
            }
        } catch (NotFoundException|NotPermittedException|ForbiddenException) {
            return null;
        }
        return null;
    }
}
