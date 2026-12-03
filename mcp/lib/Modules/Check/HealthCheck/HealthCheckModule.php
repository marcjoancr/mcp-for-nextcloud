<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck;

use Closure;
use OCA\Mcp\Mcp\Tools\RestrictedModule;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Mcp\Tools\Validation\UnknownToolException;
use OCA\Mcp\Modules\Check\HealthCheck\Access\HealthCheckAccess;
use Psr\Log\LoggerInterface;

final class HealthCheckModule implements ToolModule, RestrictedModule {
    /** @param array<string, Closure():Tool> $factories */
    public function __construct(
        private array $factories,
        private HealthCheckAccess $access,
        private ?LoggerInterface $logger = null,
    ) {
        $expected = array_keys(HealthCheckToolCatalog::definitions());
        if (array_diff($expected, array_keys($factories)) !== [] || array_diff(array_keys($factories), $expected) !== []) {
            throw new \LogicException('Factories must match the HealthCheck catalog exactly.');
        }
        foreach ($factories as $factory) {
            if (!$factory instanceof Closure) {
                throw new \LogicException('HealthCheck factories must be closures.');
            }
        }
    }

    public function definitions(): array {
        return array_values(HealthCheckToolCatalog::definitions());
    }

    public function permits(string $userId): bool {
        return $this->access->permits($userId);
    }

    public function audit(string $tool, string $userId, string $outcome, array $arguments): void {
        $this->logger?->debug('HealthCheck MCP tool outcome', ['tool' => $tool, 'uid' => $userId, 'outcome' => $outcome]);
    }

    public function call(string $name, array $arguments, string $userId): array {
        if (!isset($this->factories[$name])) {
            throw new UnknownToolException();
        }
        $tool = ($this->factories[$name])();
        if (!$tool instanceof Tool || $tool::definition()->name !== $name || $tool::definition()->operation !== 'read') {
            throw new \LogicException('Factory returned a different HealthCheck tool.');
        }
        return $tool->execute($arguments, new ToolContext($userId));
    }
}
