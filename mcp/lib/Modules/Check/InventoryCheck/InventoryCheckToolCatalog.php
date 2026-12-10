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
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReadItem;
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
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListTrackedStockAtLocation;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListCycleCounts;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReadCycleCount;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\CreateCycleCount;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\StartCycleCount;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\SetCycleCount;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\CloseCycleCount;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListAssets;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReadAsset;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ManageAsset;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReadAssetLoan;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\LoanAsset;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListOrderSheets;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReadOrderSheet;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListAssetFiles;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReadAssetFile;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\LinkAssetFile;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\DetachAssetFile;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReturnAssetLoan;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListReplenishmentPlan;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListReservations;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ReadReservation;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\ListLoans;
use OCA\Mcp\Modules\Check\InventoryCheck\Tools\CancelReservation;

final class InventoryCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [
            ListLocations::class, ListItems::class, ListBalances::class, ListMovementHistory::class, ReadItem::class, ListTrackedStockAtLocation::class,
            CreateLocation::class, UpdateLocation::class, CreateItem::class, UpdateItem::class,
            AdjustStock::class, TransferStock::class, PostStockMovement::class, IssueToProject::class, IssueToMaintenance::class,
            ListCycleCounts::class, ReadCycleCount::class, CreateCycleCount::class, StartCycleCount::class, SetCycleCount::class, CloseCycleCount::class,
            ListAssets::class, ReadAsset::class, ManageAsset::class,
            ReadAssetLoan::class, LoanAsset::class, ReturnAssetLoan::class,
            ListOrderSheets::class, ReadOrderSheet::class,
            ListAssetFiles::class,
            ReadAssetFile::class,
            LinkAssetFile::class,
            DetachAssetFile::class,
            ListReplenishmentPlan::class, ListReservations::class, ReadReservation::class, ListLoans::class, CancelReservation::class,
        ];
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
