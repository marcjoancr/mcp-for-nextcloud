<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Integration;

use Closure;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;

final class BudgetCheckNativeServices {
    public const APP = 'budgetcheck';
    public const VERSION = '1.6.1';
    public const COMPANION_VERSION = '1.6.1.1';
    public const HISTORY_COMPANION_VERSION = '1.6.1.2';
    public const TREASURY_COMPANION_VERSION = '1.6.1.3';
    public const STATEMENT_COMPANION_VERSION = '1.6.1.4';
    public const ECONOMIC_DOCUMENT_COMPANION_VERSION = '1.6.1.5';
    public const ANNUAL_PLAN_COMPANION_VERSION = '1.6.1.6';
    public const PROJECT_LINKS_COMPANION_VERSION = '1.6.1.7';
    public const MONTH_CLOSE_COMPANION_VERSION = '1.6.1.8';
    public const CONTRACT_DOCUMENT_LINK_COMPANION_VERSION = '1.6.1.9';
    public const PROCUREMENT_RECEIPT_UI_VERSION = '1.6.1.10';
    public const PROJECT_MARGIN_COMPANION_VERSION = '1.6.1.11';
    public const TRANSACTION_IMPORT_COMPANION_VERSION = '1.6.1.12';
    public const EXPENSE_REIMBURSEMENT_COMPANION_VERSION = '1.6.1.13';
    public const SUPPORTED_VERSIONS = [
        self::VERSION, self::COMPANION_VERSION, self::HISTORY_COMPANION_VERSION,
        self::TREASURY_COMPANION_VERSION, self::STATEMENT_COMPANION_VERSION, self::ECONOMIC_DOCUMENT_COMPANION_VERSION, self::ANNUAL_PLAN_COMPANION_VERSION,
        self::PROJECT_LINKS_COMPANION_VERSION, self::MONTH_CLOSE_COMPANION_VERSION, self::CONTRACT_DOCUMENT_LINK_COMPANION_VERSION, self::PROCUREMENT_RECEIPT_UI_VERSION,
        self::PROJECT_MARGIN_COMPANION_VERSION, self::TRANSACTION_IMPORT_COMPANION_VERSION, self::EXPENSE_REIMBURSEMENT_COMPANION_VERSION,
    ];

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
        return $this->internalDebtStatus() === 'available';
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function internalDebtStatus(): string {
        try {
            $service = $this->debts();
            if (!method_exists($service, 'supportsInternalDebts')) {
                return 'native_extension_required';
            }
            return $service->supportsInternalDebts() === true ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function projectWorkspaceLinks(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\ProjectWorkspaceLinkService');
    }

    public function supportsProjectWorkspaceLinks(): bool {
        return $this->projectWorkspaceLinkStatus() === 'available';
    }

    public function projectWorkspaceLinkStatus(): string {
        try {
            $service = $this->projectWorkspaceLinks();
            return $service->supportsProjectWorkspaceLinks() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function reimbursementLinks(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\ExpenseReimbursementLinkService');
    }

    public function reimbursementLinkStatus(string $expenseCheckVersion): string {
        if (!in_array($expenseCheckVersion, ExpenseCheckNativeServices::REIMBURSEMENT_LINK_VERSIONS, true)) {
            return 'native_extension_required';
        }
        try {
            return $this->reimbursementLinks()->supportsExpenseReimbursementLinks() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function projectMarginReviews(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\ProjectMarginReviewService');
    }

    public function supportsProjectMargin(): bool {
        return $this->projectMarginStatus() === 'available';
    }

    public function projectMarginStatus(): string {
        try {
            $service = $this->projectMarginReviews();
            return $service->supportsProjectMargin() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function annualPlans(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\AnnualPlanService');
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function annualPlanStatus(): string {
        try {
            $service = $this->annualPlans();
            if (!method_exists($service, 'supportsAnnualPlans')) {
                return 'native_extension_required';
            }
            return $service->supportsAnnualPlans() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function economicIntakeStatus(): string {
        $status = $this->economicDocumentStatus();
        if ($status !== 'available') {
            return $status;
        }
        try {
            return method_exists($this->economicDocuments(), 'confirmDocumentIntakeWithAllocation')
                ? 'available' : 'native_extension_required';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function economicDocuments(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\EconomicDocumentService');
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function economicDocumentStatus(): string {
        try {
            $service = $this->economicDocuments();
            if (!method_exists($service, 'supportsEconomicDocuments')) {
                return 'native_extension_required';
            }
            return $service->supportsEconomicDocuments() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function economicDocumentIntakeAllocationStatus(): string {
        try {
            $service = $this->economicDocuments();
            if (!method_exists($service, 'supportsEconomicDocumentIntakeAllocation')) {
                return 'native_extension_required';
            }
            return $service->supportsEconomicDocumentIntakeAllocation() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function statements(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\StatementImportService');
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function statementStatus(): string {
        try {
            $service = $this->statements();
            if (!method_exists($service, 'supportsStatementReconciliation')) {
                return 'native_extension_required';
            }
            return $service->supportsStatementReconciliation() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function statementChainStatus(): string {
        try {
            $service = $this->statements();
            if (!method_exists($service, 'supportsStatementChains')) {
                return 'native_extension_required';
            }
            return $service->supportsStatementChains() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function cashCommitments(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\FutureCashCommitmentService');
    }

    public function cashCommitmentStatus(): string {
        try {
            $service = $this->cashCommitments();
            if (!method_exists($service, 'supportsCommitments')) {
                return 'native_extension_required';
            }
            return $service->supportsCommitments() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function procurementLinks(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\ProcurementReceiptLinkService');
    }

    public function procurementLinkStatus(): string {
        try {
            $service = $this->procurementLinks();
            if (!method_exists($service, 'supportsProcurementReceiptLinks')) {
                return 'native_extension_required';
            }
            return $service->supportsProcurementReceiptLinks() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function treasury(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\TreasuryService');
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function treasuryStatus(): string {
        try {
            $service = $this->treasury();
            if (!method_exists($service, 'supportsTreasury') || !method_exists($service, 'previewAccountForWorkspace')) {
                return 'native_extension_required';
            }
            return $service->supportsTreasury() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function expenseSplits(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\ExpenseSplitService');
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function expenseSplitStatus(): string {
        try {
            $service = $this->expenseSplits();
            if (!method_exists($service, 'supportsExpenseSplits')) {
                return 'native_extension_required';
            }
            return $service->supportsExpenseSplits() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function partnerBalanceStatus(): string {
        try {
            $service = $this->debts();
            if (!method_exists($service, 'balanceAsOf') || !method_exists($service, 'supportsBalanceAsOf')) {
                return 'native_extension_required';
            }
            return $service->supportsBalanceAsOf() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function supportsFileReferences(): bool {
        return $this->fileReferenceStatus() === 'available';
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function fileReferenceStatus(): string {
        try {
            $service = $this->attachments();
            if (!method_exists($service, 'supportsFileReferences')) {
                return 'native_extension_required';
            }
            return $service->supportsFileReferences() === true ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function summaries(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\SummaryService');
    }

    public function budgets(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\BudgetService');
    }

    public function monthlyCloseStatus(): string {
        try {
            return method_exists($this->snapshots(), 'reviewMonth') ? 'available' : 'native_extension_required';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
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

    public function bookingStatuses(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\BookingStatusService');
    }

    public function payees(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\PayeeService');
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function occurrenceHistoryStatus(): string {
        try {
            $service = $this->recurringRules();
            if (!method_exists($service, 'occurrenceHistoryForWorkspace') || !method_exists($service, 'supportsOccurrenceHistory')) {
                return 'native_extension_required';
            }
            return $service->supportsOccurrenceHistory() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    /** @return 'available'|'native_extension_required'|'native_schema_pending' */
    public function amountRevisionStatus(): string {
        try {
            $service = $this->recurringRules();
            if (!method_exists($service, 'supportsAmountRevisions')) {
                return 'native_extension_required';
            }
            return $service->supportsAmountRevisions() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function recurringRules(): object {
        return ($this->resolve)('OCA\\BudgetCheck\\Service\\RecurringRuleService');
    }
}
