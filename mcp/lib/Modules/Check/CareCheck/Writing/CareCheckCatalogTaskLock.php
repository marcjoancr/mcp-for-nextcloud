<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;

/** Serializes MCP catalog-code checks and commits. CareCheck's native API does not use this mutex. */
final class CareCheckCatalogTaskLock {
    private const PREFIX = 'mcp/carecheck/catalog-code/';

    public function __construct(private ILockingProvider $locks) {}

    public function run(string $code, Closure $work): mixed {
        $key = hash('sha256', self::PREFIX . $code);
        try {
            $this->locks->acquireLock($key, ILockingProvider::LOCK_EXCLUSIVE);
        } catch (LockedException) {
            throw new ToolFailure(ToolFailure::LOCKED);
        }
        try {
            if (!$this->locks->isLocked($key, ILockingProvider::LOCK_EXCLUSIVE)) {
                throw new ToolFailure('CareCheck catalog locking is unavailable; nothing was written.');
            }
            return $work();
        } finally {
            $this->locks->releaseLock($key, ILockingProvider::LOCK_EXCLUSIVE);
        }
    }
}
