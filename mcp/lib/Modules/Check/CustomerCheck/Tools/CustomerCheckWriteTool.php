<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use Closure;
use OCA\Mcp\Modules\Check\CustomerCheck\Execution\CustomerCheckWriteCoordinator;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckWrites;

abstract class CustomerCheckWriteTool implements WriteTool {
    public function __construct(
        protected CustomerCheckWriteCoordinator $coordinator,
        protected CustomerCheckWrites $writes,
    ) {}
    abstract protected function snapshot(array $arguments, string $userId, bool $lock): array;
    abstract protected function apply(array $plan, string $userId): array;
    protected function afterWrite(array $plan, array $result, string $userId): array { return []; }
    protected function authorizationRecheck(): ?Closure { return null; }
    public function execute(array $arguments, ToolContext $context): array {
        return $this->coordinator->execute(
            static::definition(), $arguments, $context->userId,
            $this->snapshot(...),
            $this->apply(...),
            $this->afterWrite(...),
            $this->authorizationRecheck(),
        );
    }
    public function preview(array $arguments, ToolContext $context): array {
        return $this->coordinator->preview(
            static::definition(), $arguments, $context->userId,
            $this->snapshot(...),
        );
    }
}
