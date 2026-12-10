<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Integration;

use Closure;

/** Lazily resolves the supported InventoryCheck native services. */
final class InventoryCheckNativeServices {
    public const APP = 'inventorycheck';
    public const VERSION = '1.6.0';
    public const CYCLE_COUNT_VERSION = '1.6.0.1';
    public const ASSETS_VERSION = '1.6.0.2';
    public const TRACKED_MOVEMENT_VERSION = '1.6.0.3';
    public const TRACKED_STOCK_VERSION = '1.6.0.4';
    public const ASSET_LOANS_VERSION = '1.6.0.5';
    public const ASSET_FILES_VERSION = '1.6.0.6';
    public const QUALIFIED_VERSIONS = [self::VERSION, self::CYCLE_COUNT_VERSION, self::ASSETS_VERSION, self::TRACKED_MOVEMENT_VERSION, self::TRACKED_STOCK_VERSION, self::ASSET_LOANS_VERSION, self::ASSET_FILES_VERSION];

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function cycleCounts(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\CycleCountService');
    }

    public function cycleCampaignMapper(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Db\\CycleCampaignMapper');
    }

    public function cycleLineMapper(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Db\\CycleLineMapper');
    }

    public function locationMapper(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Db\\LocationMapper');
    }

    public function cycleCountStatus(): string {
        try {
            return method_exists($this->cycleCounts(), 'previewClose') ? 'available' : 'native_extension_required';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function assets(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\AssetService');
    }

    public function assetStatus(): string {
        try {
            return $this->assets()->supportsAssets() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function assetLoanStatus(): string {
        try {
            return method_exists($this->assets(), 'previewLoan') && method_exists($this->assets(), 'returnLoan')
                && $this->assets()->supportsAssetLoans()
                ? 'available' : 'native_extension_required';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function assetFileStatus(): string {
        try {
            $assets = $this->assets();
            if (!method_exists($assets, 'supportsAssetFiles')) {
                return 'native_extension_required';
            }
            return $assets->supportsAssetFiles() ? 'available' : 'native_schema_pending';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function lowStock(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\LowStockService');
    }

    public function orderSheets(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\OrderSheetService');
    }

    public function procurementReceipts(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Public\\ProcurementReceiptReadFacade');
    }

    public function reservations(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\ReservationService');
    }

    public function reservationMapper(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Db\\ReservationMapper');
    }

    public function loans(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\LoanService');
    }

    public function accessControl(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\AccessControlService');
    }

    public function locations(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\LocationService');
    }

    public function items(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\ItemService');
    }

    public function balances(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\BalanceService');
    }

    public function movements(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\MovementService');
    }

    public function lots(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\LotService');
    }

    public function trackedStockPageStatus(): string {
        try {
            return method_exists($this->lots(), 'lotsWithStockAtLocationPage') ? 'available' : 'native_extension_required';
        } catch (\Throwable) {
            return 'native_extension_required';
        }
    }

    public function requireTrackedSource(string $trackMode): void {
        if ($trackMode !== 'none' && !method_exists($this->movementMapper(), 'sumQtyDeltaByItemLotPerLocationForUpdate')) {
            throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure('Update InventoryCheck to enable reviewed lot or serial outbound operations.');
        }
    }

    public function movementMapper(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Db\\MovementMapper');
    }

    public function qtyScale(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\QtyScale');
    }
}
