<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Integration;

use Closure;

/** Lazily resolves only the native WorkTimeCheck services used by this read module. */
final class WorkTimeCheckNativeServices {
    public const APP = 'arbeitszeitcheck';
    public const VERSION = '1.13.1';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function permissionService(): object {
        return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\PermissionService');
    }

    public function timeEntryMapper(): object {
        return ($this->resolve)('OCA\\ArbeitszeitCheck\\Db\\TimeEntryMapper');
    }
}
