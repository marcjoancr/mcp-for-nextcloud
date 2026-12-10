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
use OCA\Mcp\Mcp\Confirmation\PlanText;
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
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\CycleCountPlanRenderer;
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\AssetPlanRenderer;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use Psr\Log\LoggerInterface;

final class InventoryCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    private const TRACKED_STOCK_TOOL = 'inventorycheck_list_tracked_stock_at_location';
    private const ASSET_FILE_TOOLS = [
        'inventorycheck_list_asset_files',
        'inventorycheck_read_asset_file',
        'inventorycheck_link_asset_file',
        'inventorycheck_detach_asset_file',
    ];
    private const ASSET_LOAN_TOOLS = ['inventorycheck_read_asset_loan', 'inventorycheck_loan_asset', 'inventorycheck_return_asset_loan'];
    private const ASSET_TOOLS = ['inventorycheck_list_assets', 'inventorycheck_read_asset', 'inventorycheck_manage_asset'];
    private const CYCLE_COUNT_TOOLS = [
        'inventorycheck_list_cycle_counts',
        'inventorycheck_read_cycle_count',
        'inventorycheck_create_cycle_count',
        'inventorycheck_start_cycle_count',
        'inventorycheck_set_cycle_count',
        'inventorycheck_close_cycle_count',
    ];

    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private InventoryCheckAccess $access,
        private ?LoggerInterface $logger = null,
        private ?Closure $cycleCountStatus = null,
        private ?Closure $assetStatus = null,
        private ?Closure $trackedStockStatus = null,
        private ?Closure $assetLoanStatus = null,
        private ?Closure $assetFileStatus = null,
    ) {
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
        return array_values(array_filter(InventoryCheckToolCatalog::definitions(),
            fn (array $definition): bool => $this->available($definition['name'])));
    }

    public function diagnosticNativeState(string $name): string {
        if (in_array($name, self::CYCLE_COUNT_TOOLS, true) && isset($this->cycleCountStatus)) {
            return ($this->cycleCountStatus)();
        }
        if (in_array($name, self::ASSET_FILE_TOOLS, true) && $this->assetFileStatus !== null) {
            return ($this->assetFileStatus)();
        }
        if (in_array($name, self::ASSET_LOAN_TOOLS, true) && $this->assetLoanStatus !== null) {
            return ($this->assetLoanStatus)();
        }
        if ($name === self::TRACKED_STOCK_TOOL && $this->trackedStockStatus !== null) {
            return ($this->trackedStockStatus)();
        }
        if (in_array($name, self::ASSET_TOOLS, true) && isset($this->assetStatus)) {
            return ($this->assetStatus)();
        }
        return 'native_extension_required';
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
            'inventorycheck_cancel_reservation' => $this->renderReservationCancellation($plan),
            'inventorycheck_manage_asset' => AssetPlanRenderer::render($plan),
            'inventorycheck_link_asset_file', 'inventorycheck_detach_asset_file' => Presentation\AssetFilePlanRenderer::render($tool, $plan),
            'inventorycheck_loan_asset' => Presentation\AssetLoanPlanRenderer::loan($plan),
            'inventorycheck_return_asset_loan' => Presentation\AssetLoanPlanRenderer::returnLoan($plan),
            'inventorycheck_create_cycle_count' => CycleCountPlanRenderer::create($plan),
            'inventorycheck_start_cycle_count' => CycleCountPlanRenderer::start($plan),
            'inventorycheck_set_cycle_count' => CycleCountPlanRenderer::count($plan),
            'inventorycheck_close_cycle_count' => CycleCountPlanRenderer::close($plan),
            'inventorycheck_adjust_stock' => InventoryCheckPlanRenderer::adjustment($plan),
            'inventorycheck_transfer_stock' => InventoryCheckPlanRenderer::transfer($plan),
            'inventorycheck_post_stock_movement' => InventoryCheckPlanRenderer::movement($plan),
            'inventorycheck_issue_to_project', 'inventorycheck_issue_to_maintenance' => InventoryCheckPlanRenderer::linkedIssue($plan),
            'inventorycheck_create_location', 'inventorycheck_update_location', 'inventorycheck_create_item', 'inventorycheck_update_item' => InventoryCheckPlanRenderer::masterData($plan),
            default => null,
        };
    }

    private function renderReservationCancellation(array $plan): string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        return implode("\n", [
            'Cancel reservation #' . (int)($target['reservationId'] ?? 0),
            'Item · ' . PlanText::quoted($before['itemName'] ?? ''),
            'Location · ' . PlanText::quoted($before['locationName'] ?? ''),
            'Reserved quantity · ' . PlanText::inline((string)($before['qty'] ?? '')),
        ]);
    }

    private function available(string $name): bool {
        return ($name !== self::TRACKED_STOCK_TOOL && !in_array($name, self::CYCLE_COUNT_TOOLS, true)
            && !in_array($name, self::ASSET_TOOLS, true) && !in_array($name, self::ASSET_LOAN_TOOLS, true)
            && !in_array($name, self::ASSET_FILE_TOOLS, true))
            || $this->diagnosticNativeState($name) === 'available';
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name]) || !$this->available($name)) {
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
