<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Access;

use OCA\Mcp\Access\ResourceScope\FilesAccessGuard;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\Files\File;
use OCP\Files\IRootFolder;

final class ContractCheckFiles {
    public function __construct(private IRootFolder $root, private FilesAccessGuard $guard, private ContractCheckNativeServices $native) {}

    public function requireReadable(string $uid, int $fileId): array {
        return $this->findReadable($uid, $fileId) ?? throw new ToolFailure(ToolFailure::NOT_FOUND);
    }

    public function assertScopeReadable(): void {
        $this->guard->clearCache(true);
        $this->guard->assertScopeReadable();
    }

    /** Check the user's current scoped Files root without requiring a live ContractCheck association. */
    public function requireVisibleFile(string $uid, int $fileId): array {
        return $this->findVisibleFile($uid, $fileId) ?? throw new ToolFailure(ToolFailure::NOT_FOUND);
    }

    public function findVisibleFile(string $uid, int $fileId): ?array {
        $this->assertScopeReadable();
        try {
            foreach ($this->root->getUserFolder($uid)->getById($fileId) as $node) {
                if (!$node instanceof File || (int)$node->getId() !== $fileId) { continue; }
                try { $this->guard->assertVisible($node); } catch (ToolFailure) { return null; }
                if (!$node->isReadable()) { return null; }
                return ['state' => 'ok', 'name' => (string)$node->getName(), 'path' => (string)$node->getPath()];
            }
        } catch (\Throwable) {
            return null;
        }
        return null;
    }

    public function findReadable(string $uid, int $fileId): ?array {
        $file = $this->findVisibleFile($uid, $fileId);
        if ($file === null) { return null; }
        $native = $this->native->documents()->resolveFor($fileId, $uid);
        return ($native['state'] ?? null) === 'ok' ? $file : null;
    }
}
