<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck;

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
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Presentation\ProjectCheckPlanRenderer;
use OCA\Mcp\Modules\Check\ProjectCheck\Presentation\ProjectCheckBillingTransitionRenderer;
use Psr\Log\LoggerInterface;

final class ProjectCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    private const MISSING_PRICE_REPORT = 'projectcheck_list_projects_without_commercial_price';
    public const COMMERCIAL_PRICE_TOOL = 'projectcheck_update_commercial_price';
    public const INTERNAL_PROJECT_TOOL = 'projectcheck_create_internal_project';
    public const BILLING_TRANSITION_TOOL = 'projectcheck_change_time_entry_billing_status';
    private const BILLING_BATCH_TOOL = 'projectcheck_change_time_entry_billing_batch';

    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private ProjectCheckAccess $access,
        private ?LoggerInterface $logger = null,
        private ?Closure $projectDetailsAvailable = null,
        private ?Closure $billingTransitionAvailable = null,
        private ?Closure $missingPriceReportAvailable = null,
    ) {
        $expected = array_keys(ProjectCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match catalog exactly');
        }
    }

    public function definitions(): array {
        $definitions = ProjectCheckToolCatalog::definitions();
        if (!$this->available(self::COMMERCIAL_PRICE_TOOL)) {
            unset($definitions[self::COMMERCIAL_PRICE_TOOL], $definitions[self::INTERNAL_PROJECT_TOOL]);
        }
        if (!$this->available(self::BILLING_TRANSITION_TOOL)) {
            unset($definitions[self::BILLING_TRANSITION_TOOL], $definitions[self::BILLING_BATCH_TOOL]);
        }
        if (!$this->available(self::MISSING_PRICE_REPORT)) {
            unset($definitions[self::MISSING_PRICE_REPORT]);
        }
        return array_values($definitions);
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('ProjectCheck MCP tool outcome', ['tool' => $tool, 'uid' => $userId, 'outcome' => $outcome]);
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('A ProjectCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            $plan = WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId);
            return ToolResult::json($plan) + ['structuredContent' => $plan];
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        $renderer = new ProjectCheckPlanRenderer();
        return match ($tool) {
            self::BILLING_TRANSITION_TOOL => (new ProjectCheckBillingTransitionRenderer())->render($plan),
            self::BILLING_BATCH_TOOL => (new ProjectCheckBillingTransitionRenderer())->renderBatch($plan),
            'projectcheck_create_own_time_entry' => $renderer->render($plan),
            'projectcheck_update_own_time_entry' => $renderer->renderUpdateTimeEntry($plan),
            'projectcheck_create_project' => $renderer->renderProject($plan),
            'projectcheck_change_project_status' => $renderer->renderStatus($plan),
            'projectcheck_create_customer' => $renderer->renderCustomer($plan),
            'projectcheck_onboard_customer_project' => $renderer->renderCustomerProject($plan),
            'projectcheck_update_project_budget' => $renderer->renderBudget($plan),
            'projectcheck_update_project' => $renderer->renderEditProject($plan),
            self::COMMERCIAL_PRICE_TOOL => $renderer->renderCommercialPrice($plan),
            self::INTERNAL_PROJECT_TOOL => $renderer->renderInternalProject($plan),
            'projectcheck_change_project_team_member', 'projectcheck_append_member_hourly_rate' => $renderer->renderTeam($plan),
            default => null,
        };
    }

    private function available(string $name): bool {
        if ($name === self::MISSING_PRICE_REPORT) {
            return $this->missingPriceReportAvailable !== null && ($this->missingPriceReportAvailable)();
        }
        if (in_array($name, [self::BILLING_TRANSITION_TOOL, self::BILLING_BATCH_TOOL], true)) {
            return $this->billingTransitionAvailable !== null && ($this->billingTransitionAvailable)();
        }
        return !in_array($name, [self::COMMERCIAL_PRICE_TOOL, self::INTERNAL_PROJECT_TOOL], true) || !isset($this->projectDetailsAvailable)
            || ($this->projectDetailsAvailable)();
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name]) || !$this->available($name)) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different tool');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('Writes must implement WriteTool');
        }
        return $tool;
    }
}
