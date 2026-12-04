<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Access;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\AudioCheck\Integration\AudioCheckNativeServices;
use OCP\Files\File;

final class AudioCheckFiles {
    public function __construct(private AudioCheckNativeServices $native, private FilesAccessGuard $files) {}

    public function assertScopeReadable(): void {
        $this->files->clearCache(true);
        $this->files->assertScopeReadable();
    }

    public function find(string $uid, int $fileId): ?File {
        try {
            $file = $this->native->fileAccess()->resolveReadableFile($uid, $fileId);
        } catch (\Throwable) {
            return null;
        }
        return $file instanceof File && $this->files->isVisible($file) ? $file : null;
    }

    public function requireFile(string $uid, int $fileId): File {
        $this->assertScopeReadable();
        return $this->find($uid, $fileId) ?? throw new ToolFailure(ToolFailure::NOT_FOUND);
    }
}
