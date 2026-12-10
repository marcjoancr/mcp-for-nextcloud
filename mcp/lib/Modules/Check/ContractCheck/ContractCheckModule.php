<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PreviewsWrites;
use OCA\Mcp\Mcp\Confirmation\RendersPlans;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCA\Mcp\Mcp\Tools\RestrictedModule;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckPlanRenderer;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckTransitionPlanRenderer;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\CostPartyPlanRenderer;
use Psr\Log\LoggerInterface;

final class ContractCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    private const BUDGET_DOCUMENT_LINK_TOOLS = [
        'contractcheck_read_budget_document_link', 'contractcheck_link_budget_document', 'contractcheck_detach_budget_document_link',
    ];
    private const COST_PARTY_TOOLS = [
        'contractcheck_read_costs',
        'contractcheck_add_cost',
        'contractcheck_update_cost',
        'contractcheck_list_parties',
        'contractcheck_read_party',
        'contractcheck_create_party',
        'contractcheck_update_party',
    ];

    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private ContractCheckAccess $access,
        private ?LoggerInterface $logger = null,
        private ?Closure $supportsCostsAndParties = null,
        private ?Closure $renewalStorageReady = null,
        private ?Closure $budgetDocumentLinkReady = null,
    ) {
        if (array_keys($factories) !== array_keys(ContractCheckToolCatalog::definitions())) {
            throw new \LogicException('Factories must match the ContractCheck catalog.');
        }
    }

    public function definitions(): array {
        return array_values(array_filter(ContractCheckToolCatalog::definitions(),
            fn (array $definition): bool => $this->available($definition['name'])));
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('ContractCheck MCP tool outcome', ['tool' => $tool, 'uid' => $userId, 'outcome' => $outcome]);
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('A ContractCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            return ContractCheckResult::structured(WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId));
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'contractcheck_create_contract_draft' => ContractCheckPlanRenderer::draft($plan),
            'contractcheck_update_contract' => ContractCheckPlanRenderer::update($plan),
            'contractcheck_link_document' => ContractCheckPlanRenderer::linkDocument($plan),
            'contractcheck_create_review_task' => ContractCheckPlanRenderer::reviewTask($plan),
            'contractcheck_upsert_renewal_task' => ContractCheckPlanRenderer::renewalTask($plan),
            'contractcheck_link_budget_document' => Presentation\ContractCheckBudgetDocumentPlanRenderer::link($plan),
            'contractcheck_detach_budget_document_link' => Presentation\ContractCheckBudgetDocumentPlanRenderer::detach($plan),
            'contractcheck_activate_contract', 'contractcheck_terminate_contract',
            'contractcheck_archive_contract', 'contractcheck_reopen_contract' => ContractCheckTransitionPlanRenderer::render($plan),
            'contractcheck_add_cost', 'contractcheck_update_cost' => CostPartyPlanRenderer::cost($plan),
            'contractcheck_create_party', 'contractcheck_update_party' => CostPartyPlanRenderer::party($plan),
            'contractcheck_unlink_document' => ContractCheckPlanRenderer::unlinkDocument($plan),
            default => null,
        };
    }

    private function available(string $name): bool {
        if (in_array($name, self::BUDGET_DOCUMENT_LINK_TOOLS, true)) {
            return $this->budgetDocumentLinkReady !== null && ($this->budgetDocumentLinkReady)();
        }
        if (in_array($name, ['contractcheck_upsert_renewal_task', 'contractcheck_plan_contract_reminder'], true)) {
            return $this->renewalStorageReady !== null && ($this->renewalStorageReady)();
        }
        return !in_array($name, self::COST_PARTY_TOOLS, true) || ($this->supportsCostsAndParties !== null && ($this->supportsCostsAndParties)());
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
            throw new \LogicException('Writes must implement WriteTool.');
        }
        return $tool;
    }
}
