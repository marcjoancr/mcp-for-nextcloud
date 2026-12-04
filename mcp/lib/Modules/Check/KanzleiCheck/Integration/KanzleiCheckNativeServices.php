<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\KanzleiCheck\Integration;

use Closure;

/** Lazily resolves only the qualified KanzleiCheck native services. */
final class KanzleiCheckNativeServices {
    public const APP = 'kanzleicheck';
    public const VERSION = '0.2.0';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function staffDoor(): object {
        return ($this->resolve)('OCA\\KanzleiCheck\\Service\\AccessDoorService');
    }

    public function contacts(): object {
        return ($this->resolve)('OCA\\KanzleiCheck\\Db\\ContactMapper');
    }

    public function requests(): object {
        return ($this->resolve)('OCA\\KanzleiCheck\\Db\\DocRequestMapper');
    }

    public function requestService(): object {
        return ($this->resolve)('OCA\\KanzleiCheck\\Service\\RequestService');
    }

    public function organisations(): object {
        return ($this->resolve)('OCA\\KanzleiCheck\\Db\\OrgMapper');
    }
}
