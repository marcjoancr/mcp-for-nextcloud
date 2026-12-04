<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Integration;

use Closure;

/** Lazily resolves only the native TourCheck services used by this read. */
final class TourCheckNativeServices {
    public const APP = 'tourcheck';
    public const VERSION = '0.1.7';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\TourCheck\\Service\\AccessControlService');
    }

    public function rounds(): object {
        return ($this->resolve)('OCA\\TourCheck\\Service\\RoundService');
    }

    public function sites(): object {
        return ($this->resolve)('OCA\\TourCheck\\Service\\SiteService');
    }

    public function incidents(): object {
        return ($this->resolve)('OCA\\TourCheck\\Db\\IncidentMapper');
    }

    public function incidentService(): object {
        return ($this->resolve)('OCA\\TourCheck\\Service\\IncidentService');
    }
}
