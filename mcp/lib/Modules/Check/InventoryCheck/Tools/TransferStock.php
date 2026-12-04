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
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckTransfers;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class TransferStock implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckTransfers $transfers, private InventoryCheckNativeServices $native) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('inventorycheck', 'inventorycheck_transfer_stock', 'edit',
            'After confirmation, atomically transfer one positive quantity of an item between two visible InventoryCheck locations.', [
                'itemId' => InventoryCheckToolDefinition::id(Translator::t('InventoryCheck item ID.')),
                'fromLocationId' => InventoryCheckToolDefinition::id(Translator::t('Visible source InventoryCheck location ID.')),
                'toLocationId' => InventoryCheckToolDefinition::id(Translator::t('Visible destination InventoryCheck location ID.')),
                'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 1000000, 'description' => 'Quantity in InventoryCheck display units.'],
                'reason' => ['type' => 'string', 'maxLength' => 512],
                'lotCode' => ['type' => 'string', 'maxLength' => 64],
            ], ['itemId', 'fromLocationId', 'toLocationId', 'quantity']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->transfers->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->transfers->snapshot(...), $this->transfers->apply(...), $this->transfers->authorize(...), $this->transfers->references(...));
        if (($result['operation']['state'] ?? null) === 'succeeded' && empty($result['operation']['replayed'])) {
            $id = $result['itemId'] ?? ($result['operation']['resource_refs']['item_id'] ?? null);
            if (is_int($id) && $id > 0) { try { $this->native->movements()->notifyLowStockAfterChange($id); } catch (\Throwable) {} }
        }
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
