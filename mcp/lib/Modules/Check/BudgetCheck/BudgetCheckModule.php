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
use Psr\Log\LoggerInterface;

final class BudgetCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    private const RECEIPT_TOOL = 'budgetcheck_attach_transaction_receipt';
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
        if (!$this->available(self::RECEIPT_TOOL)) {
            unset($definitions[self::RECEIPT_TOOL]);
        }
        if (!$this->debtCapability()) {
            $definitions = array_diff_key($definitions, array_flip(self::DEBT_TOOLS));
        }
        return array_values($definitions);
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
            'budgetcheck_create_transaction' => (new BudgetCheckPlanRenderer())->transaction($plan),
            'budgetcheck_update_transaction' => (new BudgetCheckPlanRenderer())->transactionUpdate($plan),
            'budgetcheck_attach_transaction_receipt' => (new BudgetCheckPlanRenderer())->attachReceipt($plan),
            'budgetcheck_create_workspace' => (new BudgetCheckSetupPlanRenderer())->workspace($plan),
            'budgetcheck_create_category' => (new BudgetCheckSetupPlanRenderer())->category($plan),
            'budgetcheck_add_workspace_member' => (new BudgetCheckSetupPlanRenderer())->member($plan),
            'budgetcheck_update_workspace_member' => (new BudgetCheckSetupPlanRenderer())->memberUpdate($plan),
            'budgetcheck_remove_workspace_member' => (new BudgetCheckSetupPlanRenderer())->memberRemove($plan),
            'budgetcheck_add_workspace_group' => (new BudgetCheckSetupPlanRenderer())->group($plan),
            'budgetcheck_update_workspace_group' => (new BudgetCheckSetupPlanRenderer())->groupUpdate($plan),
            'budgetcheck_remove_workspace_group' => (new BudgetCheckSetupPlanRenderer())->groupRemove($plan),
            'budgetcheck_create_recurring_expense' => (new BudgetCheckSetupPlanRenderer())->recurringExpense($plan),
            'budgetcheck_update_recurring_expense' => (new BudgetCheckSetupPlanRenderer())->recurringExpenseUpdate($plan),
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
        if ($name === self::RECEIPT_TOOL) {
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
