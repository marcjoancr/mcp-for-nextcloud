<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PreviewsWrites;
use OCA\Mcp\Mcp\Confirmation\RendersPlans;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCA\Mcp\Mcp\Tools\RestrictedModule;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckPlanRenderer;
use Psr\Log\LoggerInterface;

final class WorkTimeCheckModule implements ToolModule, PreviewsWrites, RendersPlans, RestrictedModule {
    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private WorkTimeCheckAccess $access,
        private ?LoggerInterface $logger = null,
        private ?Closure $canCorrect = null,
    ) {
        $expected = array_keys(WorkTimeCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match WorkTimeCheck catalog exactly');
        }
    }

    public function definitions(): array {
        $definitions = WorkTimeCheckToolCatalog::definitions();
        if (!$this->canCorrect()) {
            unset($definitions['worktimecheck_request_own_time_entry_correction']);
        }
        return array_values($definitions);
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('WorkTimeCheck MCP tool outcome', ['tool' => $tool, 'uid' => $userId, 'outcome' => $outcome]);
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
            throw new \LogicException('A WorkTimeCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'worktimecheck_request_own_manual_entry' => WorkTimeCheckPlanRenderer::manualEntry($plan),
            'worktimecheck_request_own_absence' => WorkTimeCheckPlanRenderer::ownAbsence($plan),
            'worktimecheck_request_own_time_entry_correction' => WorkTimeCheckPlanRenderer::ownTimeEntryCorrection($plan),
            default => null,
        };
    }

    private function resolve(string $name): Tool {
        if ($name === 'worktimecheck_request_own_time_entry_correction' && !$this->canCorrect()) {
            throw new UnknownToolException();
        }
        if (!isset($this->factories[$name])) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different WorkTimeCheck tool.');
        }
        $isWrite = WriteGate::isWrite($tool::definition()->toArray());
        if ($isWrite !== ($tool instanceof WriteTool)) {
            throw new \LogicException('WorkTimeCheck writes must implement WriteTool.');
        }
        return $tool;
    }

    private function canCorrect(): bool {
        return isset($this->canCorrect) && ($this->canCorrect)();
    }
}
