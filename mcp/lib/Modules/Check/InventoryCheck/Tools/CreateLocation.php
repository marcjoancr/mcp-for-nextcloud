<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;


final class CreateLocation extends InventoryCheckMasterDataTool {
    protected static function toolName(): string {
        return 'inventorycheck_create_location';
    }

    protected static function kind(): string {
        return 'location';
    }

    protected static function creates(): bool {
        return true;
    }

    protected static function fields(): array {
        return self::locationFields();
    }

    /** @return array<string, array<string, mixed>> */
    public static function locationFields(): array {
        return [
            'code' => [
                'type' => 'string',
                'minLength' => 1,
                'maxLength' => 32,
                'description' => 'Unique warehouse or location code.',
            ],
            'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            'kind' => ['type' => 'string', 'enum' => ['warehouse', 'shelf', 'van', 'site', 'other']],
            'notes' => ['type' => 'string', 'maxLength' => 10000],
            'parentId' => ['type' => ['integer', 'null'], 'minimum' => 1],
        ];
    }

    protected static function requiredFields(): array {
        return ['code', 'name'];
    }
}
