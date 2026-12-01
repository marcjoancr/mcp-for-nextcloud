<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Files\Creation;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\IConfig;

/** Admits qualified web-worker locking configurations for new-file creation. */
final class FileCreationLockGuard {
    public function __construct(private IConfig $config, private string $sapi = PHP_SAPI) {}

    /** Returns whether the binary publisher must use the native rename lock boundary for Redis. */
    public function assertAvailable(bool $binary = false): bool {
        // Nextcloud's DBLockingProvider is enabled by default; use its native default when the key is unset.
        $enabled = $this->config->getSystemValue('filelocking.enabled', true);
        $backend = $this->config->getSystemValue('memcache.locking', '');
        $debug = $this->config->getSystemValue('filelocking.debug', false);
        $excluded = $this->config->getSystemValue('filelocking.excluded', []);
        $webSapis = ['fpm-fcgi', 'apache2handler', 'cgi-fcgi'];

        // The database provider disables its shared-lock cache under CLI. Both publishers require normal
        // web-worker locking, including on every source and destination path.
        if (!in_array($this->sapi, $webSapis, true) || $enabled !== true || $debug !== false || $excluded !== []) {
            throw new ToolFailure(CreationMessages::lockingUnavailable());
        }
        if ($backend === '') {
            return false;
        }
        // Redis cannot emulate the database provider's shared-path cache. Only binary publication
        // has a dedicated Redis boundary, qualified against the native Nextcloud 35 rename sequence.
        if ($binary && $backend === '\OC\Memcache\Redis' && str_starts_with($this->config->getSystemValueString('version', ''), '35.0.')) {
            return true;
        }
        throw new ToolFailure(CreationMessages::lockingUnavailable());
    }
}
