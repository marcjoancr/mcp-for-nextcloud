<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckAdjustments;

final class AdjustStock implements WriteTool {
    public function __construct(
        private CheckLocalWrite $writes,
        private InventoryCheckAdjustments $adjustments,
        private InventoryCheckNativeServices $native,
    ) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            'inventorycheck_adjust_stock',
            'edit',
            'After confirmation, make one relative stock adjustment for an item and location visible to an InventoryCheck office user.',
            [
                'itemId' => InventoryCheckToolDefinition::id(Translator::t('InventoryCheck item ID.')),
                'locationId' => InventoryCheckToolDefinition::id(Translator::t('Visible InventoryCheck location ID.')),
                'delta' => ['type' => 'number', 'minimum' => -1000000, 'maximum' => 1000000, 'description' => 'Signed quantity change in display units; use a negative value to reduce stock.'],
                'reason' => ['type' => 'string', 'maxLength' => 512],
                'reasonCode' => ['type' => 'string', 'enum' => ['inventur', 'damage', 'loss', 'found', 'correction', 'other']],
                'lotCode' => ['type' => 'string', 'maxLength' => 64],
            ],
            ['itemId', 'locationId', 'delta'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->adjustments->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->adjustments->snapshot(...),
            $this->adjustments->apply(...),
            $this->adjustments->authorize(...),
            $this->adjustments->references(...),
        );
        if (($result['operation']['state'] ?? null) === 'succeeded' && empty($result['operation']['replayed'])) {
            $itemId = $result['itemId'] ?? ($result['operation']['resource_refs']['item_id'] ?? null);
            if (is_int($itemId) && $itemId > 0) {
                try { $this->native->movements()->notifyLowStockAfterChange($itemId); } catch (\Throwable) {}
            }
        }
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
