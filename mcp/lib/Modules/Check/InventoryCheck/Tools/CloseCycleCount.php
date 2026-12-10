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

final class CloseCycleCount implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckCycleCounts $cycles) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_close_cycle_count', 'edit',
            'Post a reviewed native cycle count only when every line is counted and the exact frozen lines remain conflict-free. Office access applies; MCP never abandons lines or acknowledges stock conflicts. Tracked lot/serial items remain excluded and native close rechecks tracking mode.',
            CycleCountSchema::CLOSE, ['campaignId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->cycles->closeSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->cycles->closeSnapshot(...), $this->cycles->close(...), $this->cycles->authorizeClose(...),
            InventoryCheckCycleCounts::closeReferences(...));
        // Replays have only an operation receipt and cannot send the deferred
        // notification twice. Fresh native close returns IDs only after its ledger
        // commit; CheckLocalWrite commits its outer transaction before returning.
        if (isset($result['campaign'])) {
            $result['campaign'] = $this->cycles->dispatchDeferredNotifications($result['campaign']);
        }
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
