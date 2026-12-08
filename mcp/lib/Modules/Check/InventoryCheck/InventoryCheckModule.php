<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck;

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
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\InventoryCheckPlanRenderer;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use Psr\Log\LoggerInterface;

final class InventoryCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    /** @param array<string, Closure():Tool> $factories */
    public function __construct(private array $factories, private InventoryCheckAccess $access, private ?LoggerInterface $logger = null) {
        $expected = array_keys(InventoryCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match the InventoryCheck catalog exactly');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('Factories must be closures');
            }
        }
    }

    public function definitions(): array {
        return array_values(InventoryCheckToolCatalog::definitions());
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('InventoryCheck MCP tool outcome', ['tool' => $tool, 'uid' => $userId, 'outcome' => $outcome]);
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            $plan = WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId);
            return ToolResult::json($plan) + ['structuredContent' => $plan];
        }
        if ($tool instanceof WriteTool) {
            return $tool->execute($arguments, new ToolContext($userId));
        }
        return InventoryCheckErrors::run(fn (): array => $tool->execute($arguments, new ToolContext($userId)));
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('An InventoryCheck read has no confirmation plan.');
        }
        return InventoryCheckErrors::run(fn (): array => $tool->preview($arguments, new ToolContext($userId)));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'inventorycheck_adjust_stock' => InventoryCheckPlanRenderer::adjustment($plan),
            'inventorycheck_transfer_stock' => InventoryCheckPlanRenderer::transfer($plan),
            'inventorycheck_post_stock_movement' => InventoryCheckPlanRenderer::movement($plan),
            'inventorycheck_issue_to_project', 'inventorycheck_issue_to_maintenance' => InventoryCheckPlanRenderer::linkedIssue($plan),
            'inventorycheck_create_location', 'inventorycheck_update_location', 'inventorycheck_create_item', 'inventorycheck_update_item' => InventoryCheckPlanRenderer::masterData($plan),
            default => null,
        };
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name])) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different InventoryCheck tool');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('InventoryCheck writes must implement WriteTool.');
        }
        return $tool;
    }
}
