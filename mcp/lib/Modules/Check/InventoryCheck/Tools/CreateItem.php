<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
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
            'reorderLevel' => [
                'type' => 'number', 'minimum' => 0, 'maximum' => 1000000,
                'description' => 'Reorder threshold in display units. Defaults to zero.',
            ],
            'targetStock' => [
                'type' => ['number', 'string', 'null'], 'minimum' => 0, 'maximum' => 1000000,
                'description' => 'Optional target stock in display units; null means unknown or unset.',
            ],
            'orderPackQty' => [
                'type' => ['number', 'string', 'null'], 'minimum' => 0, 'maximum' => 1000000,
                'description' => 'Optional quantity per supplier pack in display units; null means unknown.',
            ],
            'orderPackPriceMinor' => [
                'type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 100000000,
                'description' => 'Optional supplier pack price in minor currency units; null means unknown. Currency is not inferred.',
            ],
            'lastPriceMinor' => [
                'type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 100000000,
                'description' => 'Optional last purchase price in minor currency units; null means unknown. Currency is not inferred.',
            ],
            'supplierName' => ['type' => ['string', 'null'], 'maxLength' => 200],
            'supplierSku' => ['type' => ['string', 'null'], 'maxLength' => 200],
            'supplierNote' => ['type' => ['string', 'null'], 'maxLength' => 255],
            'supplierLeadDays' => [
                'type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 365,
                'description' => 'Supplier lead time in days; null means unknown.',
            ],
            'category' => [
                'type' => ['string', 'null'], 'maxLength' => 100,
                'description' => 'Must match an existing InventoryCheck category when changed.',
            ],
            'criticality' => ['type' => 'string', 'enum' => ['none', 'critical']],
        ];
    }

    protected static function requiredFields(): array {
        return ['sku', 'name'];
    }
}
