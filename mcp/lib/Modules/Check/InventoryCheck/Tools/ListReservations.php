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
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckOperationalReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListReservations implements Tool {
    public function __construct(private InventoryCheckOperationalReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            'inventorycheck_list_reservations',
            'read',
            'List InventoryCheck reservation records for one item. Native office and location access rules apply; results are bounded to 200 rows and may be truncated.',
            ['itemId' => InventoryCheckToolDefinition::id('InventoryCheck item ID.')],
            ['itemId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->reservationsForItem($arguments, $context->userId));
    }
}
