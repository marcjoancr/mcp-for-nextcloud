<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

final class UpdateLocation extends InventoryCheckMasterDataTool {
    protected static function toolName(): string {
        return 'inventorycheck_update_location';
    }

    protected static function kind(): string {
        return 'location';
    }

    protected static function creates(): bool {
        return false;
    }

    protected static function fields(): array {
        $identity = ['locationId' => InventoryCheckToolDefinition::id('InventoryCheck location ID.')];
        return $identity + CreateLocation::locationFields();
    }

    protected static function requiredFields(): array {
        return ['locationId'];
    }
}
