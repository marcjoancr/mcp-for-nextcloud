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
use OCA\Mcp\Modules\Check\InventoryCheck\CycleCounts\InventoryCheckCycleCounts;
use OCA\Mcp\Modules\Check\InventoryCheck\CycleCounts\CycleCountSchema;
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\InventoryCheckResult;

final class ListCycleCounts implements Tool {
    public function __construct(private InventoryCheckCycleCounts $cycles) {}

    public static function definition(): ToolDefinition {
        return InventoryCheckToolDefinition::build(
            'inventorycheck_list_cycle_counts',
            'List one bounded page of cycle-count campaigns at locations visible to this InventoryCheck user.',
            CycleCountSchema::LIST,
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->cycles->list($arguments, $context->userId));
    }
}
