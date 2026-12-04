<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck;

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
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Presentation\TicketCheckPlanRenderer;
use OCA\Mcp\Modules\Check\TicketCheck\Presentation\TicketCheckResult;
use Psr\Log\LoggerInterface;

final class TicketCheckModule implements ToolModule, RestrictedModule, PreviewsWrites, RendersPlans {
    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private TicketCheckAccess $access,
        private ?LoggerInterface $logger = null,
    ) {
        $expected = array_keys(TicketCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match the TicketCheck catalog exactly.');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('TicketCheck factories must be closures.');
            }
        }
    }

    public function definitions(): array {
        return array_values(TicketCheckToolCatalog::definitions());
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('TicketCheck MCP tool outcome', [
            'tool' => $tool,
            'uid' => $userId,
            'outcome' => $outcome,
        ]);
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            return TicketCheckResult::structured(WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId));
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('A TicketCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'ticketcheck_add_internal_note' => TicketCheckPlanRenderer::internalNote($plan),
            'ticketcheck_assign_ticket' => TicketCheckPlanRenderer::assignTicket($plan),
            'ticketcheck_create_ticket' => TicketCheckPlanRenderer::createTicket($plan),
            'ticketcheck_create_customer_support_ticket' => TicketCheckPlanRenderer::createCustomerSupportTicket($plan),
            default => null,
        };
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name])) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different TicketCheck tool.');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('TicketCheck writes must implement WriteTool.');
        }
        return $tool;
    }
}
