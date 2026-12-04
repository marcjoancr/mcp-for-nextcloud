<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck;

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
use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckAccess;
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckPlanRenderer;
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckResult;
use Psr\Log\LoggerInterface;

final class AudioCheckModule implements ToolModule, RestrictedModule, PreviewsWrites, RendersPlans {
    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private AudioCheckAccess $access,
        private ?LoggerInterface $logger = null,
    ) {
        $expected = array_keys(AudioCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match the AudioCheck catalog exactly.');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('AudioCheck factories must be closures.');
            }
        }
    }

    public function definitions(): array {
        return array_values(AudioCheckToolCatalog::definitions());
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('AudioCheck MCP tool outcome', [
            'tool' => $tool,
            'uid' => $userId,
            'outcome' => $outcome,
        ]);
    }

    public function call(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
            return AudioCheckResult::structured(WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId));
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }

    public function preview(string $name, array $arguments, string $userId): array {
        $tool = $this->resolve($name);
        if (!$tool instanceof WriteTool) {
            throw new \LogicException('An AudioCheck read has no confirmation plan.');
        }
        return $tool->preview($arguments, new ToolContext($userId));
    }

    public function renderPlan(string $tool, array $plan): ?string {
        return match ($tool) {
            'audiocheck_create_own_playlist' => AudioCheckPlanRenderer::playlist($plan),
            'audiocheck_rename_own_playlist' => AudioCheckPlanRenderer::rename($plan),
            'audiocheck_add_playlist_track' => AudioCheckPlanRenderer::track($plan),
            default => null,
        };
    }

    private function resolve(string $name): Tool {
        if (!isset($this->factories[$name])) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
            throw new \LogicException('Factory returned a different AudioCheck tool.');
        }
        if (WriteGate::isWrite($tool::definition()->toArray()) && !$tool instanceof WriteTool) {
            throw new \LogicException('Writes must implement WriteTool.');
        }
        return $tool;
    }
}
