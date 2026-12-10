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

final class ListAssets implements Tool {
    public function __construct(private InventoryCheckAssetsReader $reader) {}

    public static function definition(): ToolDefinition {
        return InventoryCheckToolDefinition::build(
            'inventorycheck_list_assets',
            'List serialized InventoryCheck assets and their recorded ownership and custody. Office access is required; stock quantities are separate.',
            [
                'status' => ['type' => 'string', 'enum' => ['active', 'lost', 'retired']],
                'afterId' => InventoryCheckToolDefinition::id('Continue after this native asset row ID.'),
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->list($arguments, $context->userId));
    }
}
