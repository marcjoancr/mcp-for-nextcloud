<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Integration;

use Closure;

final class BudgetCheckNativeServices {
    public const APP = 'budgetcheck';
    public const VERSION = '1.6.1';
    public const COMPANION_VERSION = '1.6.1.1';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function access(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\AccessControlService');
    }

    public function workspaces(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\WorkspaceService');
    }

    public function transactions(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\TransactionService');
    }

    public function attachments(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\TransactionAttachmentService');
    }

    public function debts(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\InternalDebtService');
    }

    public function supportsInternalDebts(): bool {
        try {
            $service = $this->debts();
            return method_exists($service, 'supportsInternalDebts')
                && $service->supportsInternalDebts() === true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function supportsFileReferences(): bool {
        try {
            $service = $this->attachments();
            return method_exists($service, 'supportsFileReferences')
                && $service->supportsFileReferences() === true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function summaries(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\SummaryService');
    }

    public function budgets(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\BudgetService');
    }

    public function snapshots(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\SnapshotService');
    }

    public function analytics(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\AnalyticsService');
    }

    public function categories(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\CategoryService');
    }

    public function recurringRules(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\RecurringRuleService');
    }
}
