<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Access;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\Files\File;
use OCP\Files\ForbiddenException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;

final class CustomerCheckEvidenceFiles {
    public function __construct(private IRootFolder $root, private FilesAccessGuard $guard) {}

    public function refresh(): void {
        $this->guard->clearCache(true);
        $this->guard->assertScopeReadable();
    }

    public function requireReadable(string $uid, int $fileId, string $etag): void {
        $this->refresh();
        if (!$this->readable($uid, $fileId, $etag)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function filter(array $record, string $uid): array {
        return ($record['available'] ?? false) === true && $this->readable($uid, $record['fileId'], $record['etag'])
            ? $record
            : ['available' => false];
    }

    private function readable(string $uid, int $fileId, string $etag): bool {
        try {
            foreach ($this->root->getUserFolder($uid)->getById($fileId) as $node) {
                if ($node instanceof File && (int)$node->getId() === $fileId && $node->isReadable()
                    && $this->guard->isVisible($node) && hash_equals($etag, (string)$node->getEtag())) {
                    return true;
                }
            }
        } catch (NotFoundException|NotPermittedException|ForbiddenException) {
            return false;
        }
        return false;
    }
}
