<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Integration;

use Closure;

/** Lazily resolves the qualified ExpenseCheck services and companion facades. */
final class ExpenseCheckNativeServices {
    public const APP = 'expensecheck';
    public const VERSION = '1.0.3';
    // The upstream 1.0.4 package still lacks the reimbursable-line persistence correction.
    public const REIMBURSEMENT_LINK_VERSIONS = [self::VERSION, '1.0.3.1', '1.0.3.2'];
    public const QUALIFIED_VERSIONS = [...self::REIMBURSEMENT_LINK_VERSIONS, '1.0.4'];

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

    public function settlementRows(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Db\\SettlementRowMapper');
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

    /** Aggregate-only project totals backed by native per-line allocation semantics. */
    public function projectTotals(): object {
        return ($this->resolve)('OCA\\ExpenseCheck\\Public\\ExpProjectAllocationTotalsReadFacade');
    }

    public function projectTotalsStatus(): string {
        try {
            $facade = $this->projectTotals();
            return method_exists($facade, 'totalsForProject')
                && defined($facade::class . '::FACADE_VERSION')
                && (int)constant($facade::class . '::FACADE_VERSION') >= 1
                ? 'available' : 'native_extension_required';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

}
