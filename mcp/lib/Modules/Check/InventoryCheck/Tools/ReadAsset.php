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
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckAssetsReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadAsset implements Tool {
    public function __construct(private InventoryCheckAssetsReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'inventorycheck',
            'inventorycheck_read_asset',
            'read',
            'Read one serialized InventoryCheck asset and a bounded newest-first immutable history page. Office access is required.',
            [
                'assetKey' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'],
                'beforeId' => InventoryCheckToolDefinition::id('Continue history before this event ID.'),
                'historyLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            ['assetKey'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->read($arguments, $context->userId));
    }
}
