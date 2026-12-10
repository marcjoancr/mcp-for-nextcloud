<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadProjectWorkspaceLink;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadWorkspaceProjectLink;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\LinkProjectWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\DetachProjectWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListAnnualPlans;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadAnnualPlan;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListAnnualPlanRevisions;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateAnnualPlan;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AppendAnnualPlanRevision;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\LinkAnnualPlanBookedActual;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListEconomicDocuments;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadEconomicDocument;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateEconomicDocument;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\IntakeEconomicDocumentWithExpenseSplit;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordEconomicDocumentPayment;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\VoidEconomicDocumentPayment;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\LinkEconomicDocumentExpense;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\SearchBudgetCheckCounterparties;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateBudgetCheckCounterparty;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTreasuryStatements;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadStatementReconciliation;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ImportTreasuryStatement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ConfirmStatementReconciliation;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\LinkConsecutiveStatements;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadTreasuryCashOutlook;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadCashCommitment;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateCashCommitment;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ResolveCashCommitment;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CancelCashCommitment;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListProcurementReceiptLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\LinkProcurementReceipt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\DetachProcurementReceipt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTreasuryAccounts;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadTreasuryAccount;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTreasuryEvents;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateTreasuryAccount;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordTreasuryEvent;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTransactions;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\DeleteTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\PromotePlannedTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTransactionReceipts;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveTransactionReceipt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListWorkspaces;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadMonthlySummary;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateMonthlyTarget;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadBudgetTargets;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ManageBudgetTargets;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ManageMonthlyClose;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadForecast;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadProjectSummary;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadProjectOperations;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReviewProjectMargin;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ImportTransactions;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\LinkExpenseReimbursement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadExpenseReimbursementLink;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AttachTransactionReceipt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListCategories;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateCategory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateCategory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\DeactivateCategory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListWorkspaceMembers;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AddWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListRecurringRules;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AddWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateRecurringExpense;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateRecurringExpense;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateRecurringIncome;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateRecurringIncome;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\PreviewRecurringOccurrences;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadRecurringOccurrenceHistory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadRecurringAmountRevisions;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ScheduleRecurringAmountRevision;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\MaterializeRecurringOccurrences;

use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListInternalDebts;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadPartnerBalance;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadPendingWork;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadWorkspaceIntegrity;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadBusinessHistory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\PlanInvoiceIntake;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadExpenseSplit;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ClassifyExpenseSplit;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\MarkOpeningDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalSettlement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReverseInternalSettlement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CancelInternalDebt;

final class BudgetCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [
            ListWorkspaces::class,
            ReadWorkspace::class,
            UpdateWorkspace::class,
            ListTransactions::class,
            ReadTransaction::class,
            DeleteTransaction::class,
            PromotePlannedTransaction::class,
            ListTransactionReceipts::class,
            RemoveTransactionReceipt::class,
            ReadMonthlySummary::class,
            ReadForecast::class,
            ReadProjectSummary::class,
            ReadProjectOperations::class,
            ReviewProjectMargin::class,
            ImportTransactions::class,
            LinkExpenseReimbursement::class,
            ReadExpenseReimbursementLink::class,
            ReadProjectWorkspaceLink::class,
            ReadWorkspaceProjectLink::class,
            LinkProjectWorkspace::class,
            DetachProjectWorkspace::class,
            CreateMonthlyTarget::class,
            ReadBudgetTargets::class,
            ManageBudgetTargets::class,
            ManageMonthlyClose::class,
            CreateTransaction::class,
            UpdateTransaction::class,
            AttachTransactionReceipt::class,
            ListCategories::class,
            CreateWorkspace::class,
            CreateCategory::class,
            UpdateCategory::class,
            DeactivateCategory::class,
            ListWorkspaceMembers::class,
            AddWorkspaceMember::class,
            UpdateWorkspaceMember::class,
            RemoveWorkspaceMember::class,
            AddWorkspaceGroup::class,
            UpdateWorkspaceGroup::class,
            RemoveWorkspaceGroup::class,
            ListRecurringRules::class,
            CreateRecurringExpense::class,
            UpdateRecurringExpense::class,
            CreateRecurringIncome::class,
            UpdateRecurringIncome::class,
            PreviewRecurringOccurrences::class,
            ReadRecurringOccurrenceHistory::class,
            ReadRecurringAmountRevisions::class,
            ScheduleRecurringAmountRevision::class,
            MaterializeRecurringOccurrences::class,
            ListInternalDebts::class,
            ReadInternalDebt::class,
            ReadPartnerBalance::class,
            ReadPendingWork::class,
            ReadWorkspaceIntegrity::class,
            ReadBusinessHistory::class,
            PlanInvoiceIntake::class,
            ReadExpenseSplit::class,
            ClassifyExpenseSplit::class,
            MarkOpeningDebt::class,
            ListTreasuryAccounts::class,
            ReadTreasuryAccount::class,
            ListTreasuryEvents::class,
            CreateTreasuryAccount::class,
            RecordTreasuryEvent::class,
            ListTreasuryStatements::class,
            ReadStatementReconciliation::class,
            ImportTreasuryStatement::class,
            ConfirmStatementReconciliation::class,
            LinkConsecutiveStatements::class,
            ReadTreasuryCashOutlook::class,
            ReadCashCommitment::class,
            CreateCashCommitment::class,
            ResolveCashCommitment::class,
            CancelCashCommitment::class,
            ListProcurementReceiptLinks::class,
            LinkProcurementReceipt::class,
            DetachProcurementReceipt::class,
            ListEconomicDocuments::class,
            ReadEconomicDocument::class,
            CreateEconomicDocument::class,
            IntakeEconomicDocumentWithExpenseSplit::class,
            RecordEconomicDocumentPayment::class,
            VoidEconomicDocumentPayment::class,
            LinkEconomicDocumentExpense::class,
            SearchBudgetCheckCounterparties::class,
            CreateBudgetCheckCounterparty::class,
            ListAnnualPlans::class,
            ReadAnnualPlan::class,
            ListAnnualPlanRevisions::class,
            CreateAnnualPlan::class,
            AppendAnnualPlanRevision::class,
            LinkAnnualPlanBookedActual::class,
            RecordInternalDebt::class,
            RecordInternalSettlement::class,
            ReverseInternalSettlement::class,
            CancelInternalDebt::class,
        ];
    }

    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $class) {
            $definition = $class::definition();
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }
}
