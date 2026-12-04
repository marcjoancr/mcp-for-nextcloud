<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Integration;

use Closure;

/** Lazily resolves only the qualified DutyCheck native services used for this read. */
final class DutyCheckNativeServices {
    public const APP = 'dutycheck';
    public const VERSION = '0.3.16';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\DutyCheck\\Service\\AccessControlService');
    }

    public function plannerLocations(): object {
        return ($this->resolve)('OCA\\DutyCheck\\Service\\PlannerLocationScopeService');
    }

    public function roster(): object {
        return ($this->resolve)('OCA\\DutyCheck\\Service\\RosterService');
    }
}
