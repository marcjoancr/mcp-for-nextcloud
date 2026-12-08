<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;


final class CreateItem extends InventoryCheckMasterDataTool {
    protected static function toolName(): string {
        return 'inventorycheck_create_item';
    }

    protected static function kind(): string {
        return 'item';
    }

    protected static function creates(): bool {
        return true;
    }

    protected static function fields(): array {
        return self::itemFields();
    }

    /** @return array<string, array<string, mixed>> */
    public static function itemFields(): array {
        return [
            'sku' => [
                'type' => 'string',
                'minLength' => 1,
                'maxLength' => 64,
                'description' => 'Unique item code.',
            ],
            'scanCode' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 128],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            'description' => ['type' => 'string', 'maxLength' => 10000],
            'uom' => [
                'type' => 'string',
                'minLength' => 1,
                'maxLength' => 32,
                'description' => 'Unit of measure, such as pcs, m, or kg.',
            ],
            'trackMode' => ['type' => 'string', 'enum' => ['none', 'lot', 'serial']],
        ];
    }

    protected static function requiredFields(): array {
        return ['sku', 'name'];
    }
}
