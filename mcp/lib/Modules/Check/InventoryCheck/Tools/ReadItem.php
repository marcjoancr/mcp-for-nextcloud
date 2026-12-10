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
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadItem implements Tool {
    public function __construct(private InventoryCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            'inventorycheck_read_item',
            'read',
            'Read one exact InventoryCheck article, including categorized supplier and restock fields. Office access is required; prices stay in minor units and no currency is inferred.',
            [
                'itemId' => InventoryCheckToolDefinition::id('Native InventoryCheck item ID.'),
            ],
            ['itemId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->readItem($arguments, $context->userId));
    }
}
