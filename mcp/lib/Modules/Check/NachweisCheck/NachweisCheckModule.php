<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PreviewsWrites;
use OCA\Mcp\Mcp\Confirmation\RendersPlans;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCA\Mcp\Mcp\Tools\RestrictedModule;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;
use OCA\Mcp\Modules\Check\NachweisCheck\Access\NachweisCheckAccess;
use OCA\Mcp\Modules\Check\NachweisCheck\Presentation\NachweisCheckPlanRenderer;
use OCA\Mcp\Modules\Check\NachweisCheck\Presentation\NachweisCheckResult;
use Psr\Log\LoggerInterface;

final class NachweisCheckModule implements ToolModule, RestrictedModule, PreviewsWrites, RendersPlans {
    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private NachweisCheckAccess $access,
        private ?LoggerInterface $logger = null,
    ) {
        $expected = array_keys(NachweisCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match the NachweisCheck catalog exactly.');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('NachweisCheck factories must be closures.');
            }
        }
    }

    public function definitions(): array {
        return array_values(NachweisCheckToolCatalog::definitions());
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('NachweisCheck MCP tool outcome', [
            'tool' => $tool,
            'uid' => $userId,
            'outcome' => $outcome,
        ]);
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            return NachweisCheckResult::structured(WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId));
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('A NachweisCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'nachweischeck_record_own_time' => NachweisCheckPlanRenderer::time($plan),
            'nachweischeck_record_receipt' => NachweisCheckPlanRenderer::receipt($plan),
            default => null,
        };
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name])) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different NachweisCheck tool.');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('Writes must implement WriteTool.');
        }
        return $tool;
    }
}
