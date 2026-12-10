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

final class SetCycleCount implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckCycleCounts $cycles) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_set_cycle_count', 'edit',
            'Record one physical quantity on a campaign line after review. Location ACL users may count; campaign-then-line locks and native quantity scaling apply.',
            CycleCountSchema::COUNT, ['campaignId', 'lineId', 'qtyCounted'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->cycles->countSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->cycles->countSnapshot(...), $this->cycles->setCount(...), $this->cycles->authorizeCount(...),
            InventoryCheckCycleCounts::countReferences(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
