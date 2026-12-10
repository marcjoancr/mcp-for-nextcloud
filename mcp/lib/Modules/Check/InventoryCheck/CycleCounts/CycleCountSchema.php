<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\CycleCounts;

final class CycleCountSchema {
    public const ID = ['type' => 'integer', 'minimum' => 1];
    public const PAGE = ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100], 'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000]];
    public const CAMPAIGN = ['campaignId' => self::ID];
    public const CLOSE = self::CAMPAIGN;
    public const LINE = self::CAMPAIGN + ['lineId' => self::ID];
    public const LIST = ['status' => ['type' => 'string', 'enum' => ['open', 'counting', 'closed']]] + self::PAGE;
    public const CREATE = [
        'locationId' => self::ID,
        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
    ];
    public const COUNT = self::LINE + [
        'qtyCounted' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1000000,
            'description' => 'Physical quantity in display units; decimal precision follows InventoryCheck quantity settings.'],
    ];
}
