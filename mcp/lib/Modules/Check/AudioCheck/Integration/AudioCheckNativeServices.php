<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Integration;

use Closure;

/** Lazily resolves only the qualified AudioCheck 1.3.15 services. */
final class AudioCheckNativeServices {
    public const APP = 'audiocheck';
    public const VERSION = '1.3.15';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\AudioCheck\\Service\\AccessControlService');
    }

    public function fileAccess(): object {
        return ($this->resolve)('OCA\\AudioCheck\\Service\\FileAccessService');
    }

    public function library(): object {
        return ($this->resolve)('OCA\\AudioCheck\\Service\\LibraryService');
    }

    public function playlists(): object {
        return ($this->resolve)('OCA\\AudioCheck\\Service\\PlaylistService');
    }
}
