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
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckOperationalReader;

final class ListLoans implements Tool {
    public function __construct(private InventoryCheckOperationalReader $reader) {}

    public static function definition(): ToolDefinition {
        return InventoryCheckToolDefinition::build(
            'inventorycheck_list_loans',
            'Read office-scoped InventoryCheck lending records. Without personId this lists open and partial loans; with personId it returns separate paged open and returned/lost history lists.',
            [
                'personId' => InventoryCheckToolDefinition::id('Optional InventoryCheck person ID to include that person’s bounded loan history.'),
                'overdueOnly' => ['type' => 'boolean', 'description' => 'Filter the overview to overdue open loans.'],
            ],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return InventoryCheckResult::structured($this->reader->loans($arguments, $context->userId));
    }
}
