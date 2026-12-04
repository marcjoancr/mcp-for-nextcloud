<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Integration;

use Closure;

/** Lazily resolves the optional ProjectCheck app's native services. */
final class ProjectCheckNativeServices {
    public const APP = 'projectcheck';
    public const VERSION = '2.0.108';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\AccessControlService');
    }

    public function projects(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\ProjectService');
    }

    public function customers(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\CustomerService');
    }

    public function budgets(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\BudgetService');
    }

    public function timeEntries(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Service\\TimeEntryService');
    }

    public function timeEntryMapper(): object {
        return ($this->resolve)('OCA\\ProjectCheck\\Db\\TimeEntryMapper');
    }
}
