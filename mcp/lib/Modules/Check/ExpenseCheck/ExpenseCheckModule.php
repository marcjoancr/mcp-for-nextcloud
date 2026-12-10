<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck;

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
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Presentation\ExpenseCheckPlanRenderer;
use OCA\Mcp\Modules\Check\ExpenseCheck\Presentation\ExpenseCheckResult;
use Psr\Log\LoggerInterface;

final class ExpenseCheckModule implements ToolModule, RestrictedModule, PreviewsWrites, RendersPlans {
    private const PROJECT_TOTALS_TOOL = 'expensecheck_read_project_expense_totals';

    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private ExpenseCheckAccess $access,
        private ?LoggerInterface $logger = null,
        private ?Closure $projectTotalsStatus = null,
    ) {
        $expected = array_keys(ExpenseCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match the ExpenseCheck catalog exactly.');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('ExpenseCheck factories must be closures.');
            }
        }
    }

    public function definitions(): array {
        $definitions = ExpenseCheckToolCatalog::definitions();
        if (!$this->projectTotalsAvailable()) {
            unset($definitions[self::PROJECT_TOTALS_TOOL]);
        }
        return array_values($definitions);
    }

    public function diagnosticNativeState(string $name): string {
        if ($name === self::PROJECT_TOTALS_TOOL && $this->projectTotalsStatus !== null) {
            return ($this->projectTotalsStatus)();
        }
        return 'native_extension_required';
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('ExpenseCheck MCP tool outcome', [
            'tool' => $tool,
            'uid' => $userId,
            'outcome' => $outcome,
        ]);
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            return ExpenseCheckResult::structured(WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId));
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('An ExpenseCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'expensecheck_create_own_expense_draft' => ExpenseCheckPlanRenderer::draft($plan),
            'expensecheck_file_own_inbox_receipt' => ExpenseCheckPlanRenderer::fileInboxReceipt($plan),
            default => null,
        };
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name]) || ($name === self::PROJECT_TOTALS_TOOL && !$this->projectTotalsAvailable())) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different ExpenseCheck tool.');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('Writes must implement WriteTool.');
        }
        return $tool;
    }

    private function projectTotalsAvailable(): bool {
        return $this->projectTotalsStatus !== null && ($this->projectTotalsStatus)() === 'available';
    }
}
