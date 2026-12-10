<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Treasury;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\Files\File;
use OCP\Files\ForbiddenException;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;

final class StatementSourceFile {
    private const MAX_BYTES = 5_000_000;

    public function __construct(private IRootFolder $root, private FilesAccessGuard $guard) {}

    public function resolve(string $uid, int $fileId): File {
        $this->guard->clearCache(true);
        $this->guard->assertScopeReadable();
        try {
            foreach ($this->root->getUserFolder($uid)->getById($fileId) as $node) {
                if ($node instanceof File && $node->getId() === $fileId && $node->isReadable() && $this->guard->isVisible($node)) {
                    return $node;
                }
            }
        } catch (NotFoundException|NotPermittedException|ForbiddenException) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        throw new ToolFailure(ToolFailure::NOT_FOUND);
    }

    public function read(File $file): string {
        if ($file->getSize() > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Statement CSV exceeds the maximum size.');
        }
        try {
            $stream = $file->fopen('r');
            if (!is_resource($stream)) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            try {
                $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
            } finally {
                fclose($stream);
            }
        } catch (NotFoundException|NotPermittedException|ForbiddenException) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if ($bytes === false) {
            throw new ToolFailure('The statement could not be read.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('Statement CSV exceeds the maximum size.');
        }
        return $bytes;
    }
}
