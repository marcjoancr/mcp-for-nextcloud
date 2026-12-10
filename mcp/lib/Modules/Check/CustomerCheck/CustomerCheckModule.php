<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck;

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
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckPlanRenderer;
use OCA\Mcp\Modules\Check\CustomerCheck\Presentation\CustomerCheckResult;
use Psr\Log\LoggerInterface;

final class CustomerCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    private const COMMERCIAL_TERMS_TOOLS = ['customercheck_read_commercial_terms', 'customercheck_append_commercial_terms'];
    private const PROPOSAL_EVIDENCE_TOOLS = ['customercheck_read_commercial_proposal_evidence', 'customercheck_attach_commercial_proposal_evidence'];
    private const DOSSIER_TOOLS = [
        'customercheck_read_dossier_link_history',
        'customercheck_link_proposal_opportunity',
        'customercheck_detach_proposal_opportunity',
    ];
    private const DOSSIER_CONTRACT_TOOLS = [
        'customercheck_link_accepted_proposal_contract',
        'customercheck_detach_accepted_proposal_contract',
    ];
    private const ACCEPTED_PROJECT_LINK_TOOLS = [
        'customercheck_read_accepted_proposal_project',
        'customercheck_link_accepted_proposal_project',
        'customercheck_detach_accepted_proposal_project',
    ];
    private const COMMERCIAL_PROPOSAL_TOOLS = [
        'customercheck_list_commercial_proposals',
        'customercheck_read_commercial_proposal',
        'customercheck_create_commercial_proposal',
        'customercheck_append_commercial_proposal_version',
        'customercheck_accept_commercial_proposal_version',
    ];

    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private CustomerCheckAccess $access,
        private ?LoggerInterface $logger = null,
        private ?Closure $termsAvailable = null,
        private ?Closure $proposalsAvailable = null,
        private ?Closure $evidenceAvailable = null,
        private ?Closure $acceptedProjectLinksAvailable = null,
        private ?Closure $dossierLinksAvailable = null,
        private ?Closure $dossierContractsAvailable = null,
    ) {
        $expected = array_keys(CustomerCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match the catalog exactly');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('Factories must be closures');
            }
        }
    }

    public function definitions(): array {
        return array_values(array_filter(CustomerCheckToolCatalog::definitions(),
            fn (array $definition): bool => $this->available($definition['name'])));
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('CustomerCheck MCP tool outcome', ['tool' => $tool, 'uid' => $userId, 'outcome' => $outcome]);
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('A CustomerCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            return CustomerCheckResult::structured(WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId));
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        if (in_array($tool, self::ACCEPTED_PROJECT_LINK_TOOLS, true)) {
            return Presentation\AcceptedProposalProjectPlanRenderer::render($tool, $plan);
        }
        return (new CustomerCheckPlanRenderer())->render($plan);
    }

    private function available(string $name): bool {
        if (in_array($name, self::DOSSIER_CONTRACT_TOOLS, true)) {
            return isset($this->dossierContractsAvailable) && ($this->dossierContractsAvailable)();
        }
        if (in_array($name, self::DOSSIER_TOOLS, true)) {
            return isset($this->dossierLinksAvailable) && ($this->dossierLinksAvailable)();
        }
        if (in_array($name, self::ACCEPTED_PROJECT_LINK_TOOLS, true)) {
            return $this->acceptedProjectLinksAvailable !== null && ($this->acceptedProjectLinksAvailable)();
        }
        if (in_array($name, self::PROPOSAL_EVIDENCE_TOOLS, true)) {
            return $this->evidenceAvailable !== null && ($this->evidenceAvailable)();
        }
        if (in_array($name, self::COMMERCIAL_PROPOSAL_TOOLS, true)) {
            return $this->proposalsAvailable !== null && ($this->proposalsAvailable)();
        }
        return !in_array($name, self::COMMERCIAL_TERMS_TOOLS, true) || !isset($this->termsAvailable) || ($this->termsAvailable)();
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name]) || !$this->available($name)) {
            throw new UnknownToolException();
        }
        $tool = $this->factories[$name]();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different tool');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('Writes must implement WriteTool');
        }
        return $tool;
    }
}
