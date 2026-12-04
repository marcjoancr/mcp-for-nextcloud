<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\InventoryCheckResult;
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckReader;

final class ListBalances implements Tool {
    public function __construct(private InventoryCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return InventoryCheckToolDefinition::build(
            'inventorycheck_list_balances',
            'List stock balances only for locations visible to you, with optional item and location filters.',
            [
                'itemId' => InventoryCheckToolDefinition::id(Translator::t('Filter by InventoryCheck item ID.')),
                'locationId' => InventoryCheckToolDefinition::id(Translator::t('Filter by a visible InventoryCheck location ID.')),
                'nonZero' => ['type' => 'boolean'],
            ],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->listBalances($arguments, $context->userId));
    }
}
