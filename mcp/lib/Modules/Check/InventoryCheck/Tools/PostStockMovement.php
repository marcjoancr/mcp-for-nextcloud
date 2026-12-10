<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckMovements;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class PostStockMovement implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckMovements $movements, private InventoryCheckNativeServices $native) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('inventorycheck', 'inventorycheck_post_stock_movement', 'edit',
            'After confirmation, post one native InventoryCheck receive or issue movement for an accessible item and location.', [
                'direction' => ['type' => 'string', 'enum' => ['receive', 'issue']],
                'itemId' => InventoryCheckToolDefinition::id(Translator::t('InventoryCheck item ID.')),
                'locationId' => InventoryCheckToolDefinition::id(Translator::t('Visible InventoryCheck location ID.')),
                'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 1000000, 'description' => 'Quantity in InventoryCheck display units.'],
                'reason' => ['type' => 'string', 'maxLength' => 512],
                'lotCode' => ['type' => 'string', 'maxLength' => 64],
                'orderSheetId' => InventoryCheckToolDefinition::id(Translator::t('Exact sent order sheet for an order-backed receipt.')),
                'locationCode' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255, 'description' => 'Scanned native location code for an order-backed receipt.'],
            ], ['direction', 'itemId', 'locationId', 'quantity']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->movements->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->movements->snapshot(...), $this->movements->apply(...), $this->movements->authorize(...), $this->movements->references(...));
        if (($result['operation']['state'] ?? null) === 'succeeded' && empty($result['operation']['replayed']) && ($arguments['direction'] ?? null) === 'receive') {
            $itemId = $result['itemId'] ?? ($result['operation']['resource_refs']['item_id'] ?? null);
            if (is_int($itemId) && $itemId > 0) { try { $this->native->movements()->notifyLowStockAfterChange($itemId); } catch (\Throwable) {} }
        }
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
