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

    public function findReadable(string $uid, int $fileId): ?array {
        $this->assertScopeReadable();
        foreach ($this->root->getUserFolder($uid)->getById($fileId) as $node) {
            if (!$node instanceof File || (int)$node->getId() !== $fileId) { continue; }
            try { $this->guard->assertVisible($node); } catch (ToolFailure) { return null; }
            if (!$node->isReadable()) { break; }
            $native = $this->native->documents()->resolveFor($fileId, $uid);
            if (($native['state'] ?? null) !== 'ok') { break; }
            return ['state' => 'ok', 'name' => (string)$node->getName(), 'path' => (string)$node->getPath()];
        }
        return null;
    }
}
