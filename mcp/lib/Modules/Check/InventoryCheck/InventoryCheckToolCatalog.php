<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListBalances;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListItems;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListLocations;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\AdjustStock;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\TransferStock;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\PostStockMovement;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\IssueToProject;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\IssueToMaintenance;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\CreateLocation;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\UpdateLocation;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\CreateItem;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\UpdateItem;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListMovementHistory;

final class InventoryCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListLocations::class, ListItems::class, ListBalances::class, ListMovementHistory::class, CreateLocation::class, UpdateLocation::class, CreateItem::class, UpdateItem::class, AdjustStock::class, TransferStock::class, PostStockMovement::class, IssueToProject::class, IssueToMaintenance::class];
    }

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $tool) {
            $definition = $tool::definition();
            if (isset($definitions[$definition->name])) {
                throw new \LogicException('Duplicate tool: ' . $definition->name);
            }
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }
}
