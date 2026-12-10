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

final class ReadOrderSheet implements Tool {
    public function __construct(private InventoryCheckOrderSheets $orders) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck', 'inventorycheck_read_order_sheet', 'read',
            'Read an exact order sheet and its native ordered and received item quantities. Prices retain their native minor units and unknown currency.',
            ['orderSheetId' => ['type' => 'integer', 'minimum' => 1]], ['orderSheetId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->orders->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
