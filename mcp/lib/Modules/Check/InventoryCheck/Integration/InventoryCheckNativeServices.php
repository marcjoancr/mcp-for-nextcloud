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

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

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

    public function movementMapper(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Db\\MovementMapper');
    }

    public function qtyScale(): object {
        return ($this->resolve)('OCA\\InventoryCheck\\Service\\QtyScale');
    }
}
