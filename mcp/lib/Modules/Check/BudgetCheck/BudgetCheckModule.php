<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PreviewsWrites;
use OCA\Mcp\Mcp\Confirmation\RendersPlans;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\RestrictedModule;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\BudgetCheckPlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\BudgetCheckSetupPlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\InternalDebtPlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\ExpenseSplitPlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\EconomicDocumentPlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\AnnualPlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\ProjectWorkspaceLinkPlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\MonthlyClosePlanRenderer;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\TreasuryPlanRenderer;
use Psr\Log\LoggerInterface;

final class BudgetCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    private const AMOUNT_REVISION_TOOLS = ['budgetcheck_read_recurring_amount_revisions', 'budgetcheck_schedule_recurring_amount_revision'];
    private const OCCURRENCE_HISTORY_TOOL = 'budgetcheck_read_recurring_occurrence_history';
    private const SPLIT_TOOLS = ['budgetcheck_read_expense_split', 'budgetcheck_classify_expense_split', 'budgetcheck_mark_opening_debt'];
    private const STATEMENT_CHAIN_TOOL = 'budgetcheck_link_consecutive_statements';
    private const ECONOMIC_INTAKE_TOOL = 'budgetcheck_intake_economic_document_with_expense_split';
    private const ECONOMIC_INTAKE_TOOLS = [self::ECONOMIC_INTAKE_TOOL, 'budgetcheck_plan_invoice_intake'];
    private const MONTH_CLOSE_TOOL = 'budgetcheck_manage_monthly_close';
    private const MARGIN_REVIEW_TOOL = 'budgetcheck_review_project_margin';
    private const TRANSACTION_IMPORT_TOOL = 'budgetcheck_import_transactions';
    private const REIMBURSEMENT_LINK_TOOLS = ['budgetcheck_link_expense_reimbursement', 'budgetcheck_read_expense_reimbursement_link'];
    private const PROJECT_LINK_TOOLS = [
        'budgetcheck_read_project_workspace_link',
        'budgetcheck_read_workspace_project_link',
        'budgetcheck_link_project_workspace',
        'budgetcheck_detach_project_workspace',
    ];
    private const ANNUAL_PLAN_TOOLS = [
        'budgetcheck_list_annual_plans',
        'budgetcheck_read_annual_plan',
        'budgetcheck_list_annual_plan_revisions',
        'budgetcheck_create_annual_plan',
        'budgetcheck_append_annual_plan_revision',
        'budgetcheck_link_annual_plan_actual',
    ];
    private const ECONOMIC_DOCUMENT_TOOLS = [
        'budgetcheck_list_economic_documents',
        'budgetcheck_read_economic_document',
        'budgetcheck_create_economic_document',
        'budgetcheck_record_economic_document_payment',
        'budgetcheck_void_economic_document_payment',
        'budgetcheck_link_economic_document_expense',
    ];
    private const STATEMENT_TOOLS = [
        'budgetcheck_list_treasury_statements', 'budgetcheck_read_statement_reconciliation',
        'budgetcheck_import_treasury_statement', 'budgetcheck_confirm_statement_reconciliation',
    ];
    private const PROCUREMENT_LINK_TOOLS = [
        'budgetcheck_list_procurement_receipt_links',
        'budgetcheck_link_procurement_receipt',
        'budgetcheck_detach_procurement_receipt',
    ];
    private const CASH_COMMITMENT_TOOLS = [
        'budgetcheck_read_treasury_cash_outlook',
        'budgetcheck_read_cash_commitment',
        'budgetcheck_create_cash_commitment',
        'budgetcheck_resolve_cash_commitment',
        'budgetcheck_cancel_cash_commitment',
    ];
    private const TREASURY_TOOLS = [
        'budgetcheck_list_treasury_accounts', 'budgetcheck_read_treasury_account', 'budgetcheck_list_treasury_events',
        'budgetcheck_create_treasury_account', 'budgetcheck_record_treasury_event',
    ];
    private const PARTNER_BALANCE_TOOL = 'budgetcheck_read_partner_balance';
    private const REFERENCE_TOOLS = ['budgetcheck_attach_transaction_receipt', 'budgetcheck_remove_transaction_receipt'];
    private const DEBT_TOOLS = [
        'budgetcheck_list_internal_debts',
        'budgetcheck_read_internal_debt',
        'budgetcheck_record_internal_debt',
        'budgetcheck_record_internal_settlement',
        'budgetcheck_reverse_internal_settlement',
        'budgetcheck_cancel_internal_debt',
    ];

    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private BudgetCheckAccess $access,
        private ?LoggerInterface $logger = null,
        private ?Closure $canAttachFiles = null,
        private ?Closure $canUseDebts = null,
        private ?Closure $debtStatus = null,
        private ?Closure $receiptStatus = null,
        private ?Closure $partnerBalanceStatus = null,
        private ?Closure $expenseSplitStatus = null,
        private ?Closure $amountRevisionStatus = null,
        private ?Closure $occurrenceHistoryStatus = null,
        private ?Closure $treasuryStatus = null,
        private ?Closure $statementStatus = null,
        private ?Closure $economicDocumentStatus = null,
        private ?Closure $annualPlanStatus = null,
        private ?Closure $projectWorkspaceLinkStatus = null,
        private ?Closure $monthlyCloseStatus = null,
        private ?Closure $economicIntakeStatus = null,
        private ?Closure $statementChainStatus = null,
        private ?Closure $cashCommitmentStatus = null,
        private ?Closure $procurementLinkStatus = null,
        private ?Closure $marginReviewStatus = null,
        private ?Closure $transactionImportStatus = null,
        private ?Closure $reimbursementLinkStatus = null,
    ) {
        if (array_keys($factories) !== array_keys(BudgetCheckToolCatalog::definitions())) {
            throw new \LogicException('Factories must match the BudgetCheck catalog.');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('BudgetCheck factories must be closures.');
            }
        }
    }

    public function definitions(): array {
        $definitions = BudgetCheckToolCatalog::definitions();
        if (!$this->available(self::REFERENCE_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::REFERENCE_TOOLS));
        }
        if (!$this->debtCapability()) {
            $definitions = array_diff_key($definitions, array_flip(self::DEBT_TOOLS));
        }
        if (!$this->available(self::OCCURRENCE_HISTORY_TOOL)) {
            unset($definitions[self::OCCURRENCE_HISTORY_TOOL]);
        }
        if (!$this->available(self::AMOUNT_REVISION_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::AMOUNT_REVISION_TOOLS));
        }
        if (!$this->available(self::SPLIT_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::SPLIT_TOOLS));
        }
        if (!$this->available(self::PARTNER_BALANCE_TOOL)) {
            unset($definitions[self::PARTNER_BALANCE_TOOL]);
        }
        if (!$this->available(self::PROCUREMENT_LINK_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::PROCUREMENT_LINK_TOOLS));
        }
        if (!$this->available(self::CASH_COMMITMENT_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::CASH_COMMITMENT_TOOLS));
        }
        if (!$this->available(self::TREASURY_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::TREASURY_TOOLS));
        }
        if (!$this->available(self::STATEMENT_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::STATEMENT_TOOLS));
        }
        if (!$this->available(self::ECONOMIC_DOCUMENT_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::ECONOMIC_DOCUMENT_TOOLS));
        }
        if (!$this->available(self::ANNUAL_PLAN_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::ANNUAL_PLAN_TOOLS));
        }
        if (!$this->available(self::PROJECT_LINK_TOOLS[0])) {
            $definitions = array_diff_key($definitions, array_flip(self::PROJECT_LINK_TOOLS));
        }
        if (!$this->available(self::MONTH_CLOSE_TOOL)) {
            unset($definitions[self::MONTH_CLOSE_TOOL]);
        }
        foreach ([...self::ECONOMIC_INTAKE_TOOLS, self::STATEMENT_CHAIN_TOOL, self::MARGIN_REVIEW_TOOL, self::TRANSACTION_IMPORT_TOOL, ...self::REIMBURSEMENT_LINK_TOOLS] as $tool) {
            if (!$this->available($tool)) {
                unset($definitions[$tool]);
            }
        }
        return array_values($definitions);
    }

    public function diagnosticNativeState(string $name): string {
        if (in_array($name, self::REIMBURSEMENT_LINK_TOOLS, true) && $this->reimbursementLinkStatus !== null) {
            return ($this->reimbursementLinkStatus)();
        }
        if ($name === self::TRANSACTION_IMPORT_TOOL && $this->transactionImportStatus !== null) {
            return ($this->transactionImportStatus)();
        }
        if ($name === self::MARGIN_REVIEW_TOOL && $this->marginReviewStatus !== null) {
            return ($this->marginReviewStatus)();
        }
        if (in_array($name, self::PROCUREMENT_LINK_TOOLS, true) && $this->procurementLinkStatus !== null) {
            return ($this->procurementLinkStatus)();
        }
        if (in_array($name, self::CASH_COMMITMENT_TOOLS, true) && $this->cashCommitmentStatus !== null) {
            return ($this->cashCommitmentStatus)();
        }
        if ($name === self::STATEMENT_CHAIN_TOOL && $this->statementChainStatus !== null) {
            return ($this->statementChainStatus)();
        }
        if (in_array($name, self::ECONOMIC_INTAKE_TOOLS, true) && $this->economicIntakeStatus !== null) {
            return ($this->economicIntakeStatus)();
        }
        if ($name === self::MONTH_CLOSE_TOOL && isset($this->monthlyCloseStatus)) {
            return ($this->monthlyCloseStatus)();
        }
        if (in_array($name, self::PROJECT_LINK_TOOLS, true) && isset($this->projectWorkspaceLinkStatus)) {
            return ($this->projectWorkspaceLinkStatus)();
        }
        if (in_array($name, self::ANNUAL_PLAN_TOOLS, true) && isset($this->annualPlanStatus)) {
            return ($this->annualPlanStatus)();
        }
        if (in_array($name, self::ECONOMIC_DOCUMENT_TOOLS, true) && isset($this->economicDocumentStatus)) {
            return ($this->economicDocumentStatus)();
        }
        if (in_array($name, self::STATEMENT_TOOLS, true) && isset($this->statementStatus)) {
            return ($this->statementStatus)();
        }
        if (in_array($name, self::TREASURY_TOOLS, true) && isset($this->treasuryStatus)) {
            return ($this->treasuryStatus)();
        }
        if ($name === self::PARTNER_BALANCE_TOOL && isset($this->partnerBalanceStatus)) {
            return ($this->partnerBalanceStatus)();
        }
        if (in_array($name, self::SPLIT_TOOLS, true) && isset($this->expenseSplitStatus)) {
            return ($this->expenseSplitStatus)();
        }
        if (in_array($name, self::AMOUNT_REVISION_TOOLS, true) && isset($this->amountRevisionStatus)) {
            return ($this->amountRevisionStatus)();
        }
        if ($name === self::OCCURRENCE_HISTORY_TOOL && isset($this->occurrenceHistoryStatus)) {
            return ($this->occurrenceHistoryStatus)();
        }
        if (in_array($name, self::DEBT_TOOLS, true) && isset($this->debtStatus)) {
            return ($this->debtStatus)();
        }
        if (in_array($name, self::REFERENCE_TOOLS, true) && isset($this->receiptStatus)) {
            return ($this->receiptStatus)();
        }
        return 'native_extension_or_schema_required';
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('BudgetCheck MCP tool outcome', ['tool' => $tool, 'uid' => $userId, 'outcome' => $outcome]);
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            $plan = WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId);
            return ToolResult::json($plan) + ['structuredContent' => $plan];
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('A BudgetCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'budgetcheck_create_monthly_target' => (new BudgetCheckPlanRenderer())->render($plan),
            'budgetcheck_manage_monthly_close' => MonthlyClosePlanRenderer::render($plan),
            'budgetcheck_manage_targets' => (new BudgetCheckSetupPlanRenderer())->budgetTargets($plan),
            'budgetcheck_create_transaction' => (new BudgetCheckPlanRenderer())->transaction($plan),
            'budgetcheck_update_transaction' => (new BudgetCheckPlanRenderer())->transactionUpdate($plan),
            'budgetcheck_attach_transaction_receipt' => (new BudgetCheckPlanRenderer())->attachReceipt($plan),
            'budgetcheck_remove_transaction_receipt' => (new BudgetCheckPlanRenderer())->removeReceipt($plan),
            'budgetcheck_delete_transaction' => (new BudgetCheckPlanRenderer())->transactionDelete($plan),
            'budgetcheck_promote_planned_transaction' => (new BudgetCheckPlanRenderer())->transactionPromote($plan),
            'budgetcheck_create_workspace' => (new BudgetCheckSetupPlanRenderer())->workspace($plan),
            'budgetcheck_update_workspace' => (new BudgetCheckSetupPlanRenderer())->settings('Update workspace', $plan),
            'budgetcheck_update_category' => (new BudgetCheckSetupPlanRenderer())->settings('Update category', $plan),
            'budgetcheck_deactivate_category' => (new BudgetCheckSetupPlanRenderer())->settings('Deactivate category', $plan),
            'budgetcheck_create_category' => (new BudgetCheckSetupPlanRenderer())->category($plan),
            'budgetcheck_add_workspace_member' => (new BudgetCheckSetupPlanRenderer())->member($plan),
            'budgetcheck_update_workspace_member' => (new BudgetCheckSetupPlanRenderer())->memberUpdate($plan),
            'budgetcheck_remove_workspace_member' => (new BudgetCheckSetupPlanRenderer())->memberRemove($plan),
            'budgetcheck_add_workspace_group' => (new BudgetCheckSetupPlanRenderer())->group($plan),
            'budgetcheck_update_workspace_group' => (new BudgetCheckSetupPlanRenderer())->groupUpdate($plan),
            'budgetcheck_remove_workspace_group' => (new BudgetCheckSetupPlanRenderer())->groupRemove($plan),
            'budgetcheck_create_recurring_expense' => (new BudgetCheckSetupPlanRenderer())->recurringExpense($plan),
            'budgetcheck_update_recurring_expense' => (new BudgetCheckSetupPlanRenderer())->recurringExpenseUpdate($plan),
            'budgetcheck_create_recurring_income' => (new BudgetCheckSetupPlanRenderer())->recurringExpense($plan, 'income'),
            'budgetcheck_update_recurring_income' => (new BudgetCheckSetupPlanRenderer())->recurringExpenseUpdate($plan, 'income'),
            'budgetcheck_materialize_recurring_occurrences' => (new BudgetCheckSetupPlanRenderer())->materializeOccurrences($plan),
            'budgetcheck_schedule_recurring_amount_revision' => (new BudgetCheckSetupPlanRenderer())->scheduleAmountRevision($plan),
            'budgetcheck_classify_expense_split' => (new ExpenseSplitPlanRenderer())->split($plan),
            'budgetcheck_mark_opening_debt' => (new ExpenseSplitPlanRenderer())->opening($plan),
            'budgetcheck_create_treasury_account' => (new TreasuryPlanRenderer())->account($plan),
            'budgetcheck_record_treasury_event' => (new TreasuryPlanRenderer())->event($plan),
            'budgetcheck_create_counterparty' => (new EconomicDocumentPlanRenderer())->counterparty($plan),
            'budgetcheck_create_economic_document' => (new EconomicDocumentPlanRenderer())->document($plan),
            'budgetcheck_create_cash_commitment', 'budgetcheck_resolve_cash_commitment', 'budgetcheck_cancel_cash_commitment' => Presentation\CashCommitmentPlanRenderer::render($tool, $plan),
            'budgetcheck_link_procurement_receipt', 'budgetcheck_detach_procurement_receipt' => Presentation\ProcurementReceiptPlanRenderer::render($tool, $plan),
            self::STATEMENT_CHAIN_TOOL => Presentation\StatementChainPlanRenderer::render($plan),
            self::ECONOMIC_INTAKE_TOOL => (new Presentation\EconomicDocumentIntakeAllocationPlanRenderer())->render($plan),
            'budgetcheck_record_economic_document_payment' => (new EconomicDocumentPlanRenderer())->payment($plan),
            'budgetcheck_void_economic_document_payment' => (new EconomicDocumentPlanRenderer())->voidPayment($plan),
            'budgetcheck_link_economic_document_expense' => (new EconomicDocumentPlanRenderer())->allocation($plan),
            'budgetcheck_create_annual_plan', 'budgetcheck_append_annual_plan_revision' => (new AnnualPlanRenderer())->revision($plan),
            'budgetcheck_link_project_workspace' => (new ProjectWorkspaceLinkPlanRenderer())->link($plan),
            'budgetcheck_detach_project_workspace' => (new ProjectWorkspaceLinkPlanRenderer())->detach($plan),
            'budgetcheck_link_annual_plan_actual' => (new AnnualPlanRenderer())->actual($plan),
            'budgetcheck_record_internal_debt',
            'budgetcheck_record_internal_settlement',
            'budgetcheck_reverse_internal_settlement',
            'budgetcheck_cancel_internal_debt' => (new InternalDebtPlanRenderer())->render($tool, $plan),
            default => null,
        };
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name]) || !$this->available($name)) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different tool.');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('BudgetCheck write tool ' . $tool::class . ' must implement WriteTool.');
        }
        return $tool;
    }

    private function available(string $name): bool {
        if (in_array($name, [self::MARGIN_REVIEW_TOOL, self::TRANSACTION_IMPORT_TOOL, ...self::REIMBURSEMENT_LINK_TOOLS], true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if ($name === self::MONTH_CLOSE_TOOL || in_array($name, self::ECONOMIC_INTAKE_TOOLS, true) || $name === self::STATEMENT_CHAIN_TOOL) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::PROJECT_LINK_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::ANNUAL_PLAN_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::ECONOMIC_DOCUMENT_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::PROCUREMENT_LINK_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::CASH_COMMITMENT_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::STATEMENT_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::TREASURY_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if ($name === self::PARTNER_BALANCE_TOOL) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::SPLIT_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::AMOUNT_REVISION_TOOLS, true)) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if ($name === self::OCCURRENCE_HISTORY_TOOL) {
            return $this->diagnosticNativeState($name) === 'available';
        }
        if (in_array($name, self::REFERENCE_TOOLS, true)) {
            return isset($this->canAttachFiles) && ($this->canAttachFiles)();
        }
        if (in_array($name, self::DEBT_TOOLS, true)) {
            return $this->debtCapability();
        }
        return true;
    }

    private function debtCapability(): bool {
        return isset($this->canUseDebts) && ($this->canUseDebts)();
    }
}
