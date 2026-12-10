<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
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
use OCA\Mcp\Modules\Check\InventoryCheck\CycleCounts\InventoryCheckCycleCounts;
use OCA\Mcp\Modules\Check\InventoryCheck\CycleCounts\CycleCountSchema;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateCycleCount implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckCycleCounts $cycles) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_create_cycle_count', 'create',
            'Create a native cycle-count campaign at an active location. Review the exact location and name; native create selects currently active untracked items at confirmation. Lot/serial-tracked items are excluded.',
            CycleCountSchema::CREATE, ['locationId', 'name'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->cycles->createSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->cycles->createSnapshot(...), $this->cycles->create(...), $this->cycles->authorizeCreate(...),
            InventoryCheckCycleCounts::campaignReferences(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
