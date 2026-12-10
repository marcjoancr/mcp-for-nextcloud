<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckOrderSheets;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListOrderSheets implements Tool {
    public function __construct(private InventoryCheckOrderSheets $orders) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_list_order_sheets', 'read',
            'Read order sheets visible to InventoryCheck Office users. Native estimates do not certify a purchase price, invoice or cash movement.',
            ['status' => ['type' => 'string', 'enum' => ['draft', 'sent', 'received', 'cancelled']],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000]], [],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->orders->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
