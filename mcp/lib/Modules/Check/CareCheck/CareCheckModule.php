<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PreviewsWrites;
use OCA\Mcp\Mcp\Confirmation\RendersPlans;
use OCA\Mcp\Mcp\Confirmation\WriteGate;
use OCA\Mcp\Mcp\Tools\RestrictedModule;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CareCheck\Presentation\CareCheckPlanRenderer;
use OCA\Mcp\Modules\Check\CareCheck\Presentation\CareCheckResult;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;
use OCA\Mcp\Modules\Check\CareCheck\Access\CareCheckAccess;
use Psr\Log\LoggerInterface;

final class CareCheckModule implements ToolModule, RestrictedModule, PreviewsWrites, RendersPlans {
	/** @param array<string, Closure():Tool> $factories */
	public function __construct(
		private array $factories,
		private CareCheckAccess $access,
		private ?LoggerInterface $logger = null,
	) {
		$expected = array_keys(CareCheckToolCatalog::definitions());
		if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
			throw new \LogicException('Factories must match the CareCheck catalog exactly.');
		}
		foreach ($factories as $factory) {
			if (!$factory instanceof Closure) {
				throw new \LogicException('CareCheck factories must be closures.');
			}
		}
	}

	public function definitions(): array {
		return array_values(CareCheckToolCatalog::definitions());
	}

	public function permits(string $userId): bool {
		return $this->access->permits($userId);
	}

	public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
		$this->logger?->debug('CareCheck MCP tool outcome', [
			'tool' => $tool,
			'uid' => $userId,
			'outcome' => $outcome,
		]);
	}

	public function call(string $name, array $arguments, string $userId): array {
		if (!isset($this->factories[$name])) {
			throw new UnknownToolException();
		}
		$tool = ($this->factories[$name])();
		if (!$tool instanceof Tool || $tool::definition()->name !== $name) {
			throw new \LogicException('Factory returned a different CareCheck tool.');
		}
		if ($tool instanceof WriteTool && !WriteGate::confirmed($arguments)) {
			return CareCheckResult::structured(WriteGate::plan($this, $tool::definition()->toArray(), $arguments, $userId));
		}
		return $tool->execute($arguments, new ToolContext($userId));
	}

	public function preview(string $name, array $arguments, string $userId): array {
		if (!isset($this->factories[$name])) throw new UnknownToolException();
		$tool = ($this->factories[$name])();
		if (!$tool instanceof WriteTool) throw new \LogicException('A CareCheck read has no confirmation plan.');
		return $tool->preview($arguments, new ToolContext($userId));
	}

	public function renderPlan(string $tool, array $plan): ?string {
		return $tool === 'carecheck_create_catalog_task' ? CareCheckPlanRenderer::catalogTask($plan) : null;
	}
}
