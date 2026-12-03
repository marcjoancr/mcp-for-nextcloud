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
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckReader;

final class ListLocations implements Tool {
    public function __construct(private InventoryCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return InventoryCheckToolDefinition::build(
            'inventorycheck_list_locations',
            'List InventoryCheck locations visible to you, with bounded pagination.',
            [
                'active' => ['type' => 'boolean'],
                'query' => ['type' => 'string', 'maxLength' => 255],
            ],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->listLocations($arguments, $context->userId));
    }
}
