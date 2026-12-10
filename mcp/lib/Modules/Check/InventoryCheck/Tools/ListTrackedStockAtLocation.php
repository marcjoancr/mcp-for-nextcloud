<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\InventoryCheckResult;
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckTrackedStockPageReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListTrackedStockAtLocation implements Tool {
    public function __construct(private InventoryCheckTrackedStockPageReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            'inventorycheck_list_tracked_stock_at_location',
            'read',
            'Read one keyset page of exact lot or serial quantities for one accessible InventoryCheck item at one accessible location. The result is scoped to that location and is not an ownership record.',
            [
                'itemId' => InventoryCheckToolDefinition::id('Native InventoryCheck item ID.'),
                'locationId' => InventoryCheckToolDefinition::id('One native location ID inside the caller’s location ACL.'),
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'afterCode' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
            ],
            ['itemId', 'locationId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->read($arguments, $context->userId));
    }
}
