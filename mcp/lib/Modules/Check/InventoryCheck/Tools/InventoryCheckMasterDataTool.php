<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckMasterData;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

abstract class InventoryCheckMasterDataTool implements WriteTool {
    public function __construct(
        private CheckLocalWrite $writes,
        private InventoryCheckMasterData $masterData,
    ) {}

    abstract protected static function toolName(): string;
    abstract protected static function kind(): string;
    abstract protected static function creates(): bool;
    abstract protected static function fields(): array;
    abstract protected static function requiredFields(): array;

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            static::toolName(),
            static::creates() ? 'create' : 'edit',
            'After confirmation, update InventoryCheck master data. InventoryCheck office permissions apply.',
            static::fields(),
            static::requiredFields(),
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(
            static::definition(),
            $arguments,
            $context->userId,
            fn (array $input, string $uid, bool $lock): array => $this->masterData->snapshot(
                $input,
                $uid,
                $lock,
                static::kind(),
                static::creates(),
            ),
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            static::definition(),
            $arguments,
            $context->userId,
            fn (array $input, string $uid, bool $lock): array => $this->masterData->snapshot(
                $input,
                $uid,
                $lock,
                static::kind(),
                static::creates(),
            ),
            fn (array $state, string $uid): array => $this->masterData->apply(
                $state,
                $uid,
                static::kind(),
                static::creates(),
            ),
            fn (array $input, string $uid, array $refs): mixed => $this->masterData->authorize(
                $input,
                $uid,
                $refs,
                static::kind(),
                static::creates(),
            ),
            fn (array $written): array => $this->masterData->references($written, static::kind()),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
