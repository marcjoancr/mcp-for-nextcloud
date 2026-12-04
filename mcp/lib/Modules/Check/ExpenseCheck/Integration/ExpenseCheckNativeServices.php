<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Integration;

use Closure;

/** Lazily resolves only the qualified ExpenseCheck 1.0.3 services. */
final class ExpenseCheckNativeServices {
    public const APP = 'expensecheck';
    public const VERSION = '1.0.3';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Service\\AccessControlService');
    }

    public function lifecycle(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Service\\ClaimLifecycleService');
    }

    public function claims(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Db\\ClaimMapper');
    }

    public function lines(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Db\\ClaimLineMapper');
    }

    public function attachments(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Db\\AttachmentMapper');
    }

    public function attachmentService(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Service\\AttachmentService');
    }

    public function settings(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Service\\SettingsService');
    }

}
