<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\CreateOwnExpenseDraft;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\FileOwnInboxReceipt;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\ListOwnExpenses;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\ListOwnReceiptItems;
use OCA\Mcp\Modules\Check\ExpenseCheck\Tools\ReadProjectExpenseTotals;

final class ExpenseCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListOwnExpenses::class, ListOwnReceiptItems::class, CreateOwnExpenseDraft::class, FileOwnInboxReceipt::class, ReadProjectExpenseTotals::class];
    }

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $tool) {
            $definition = $tool::definition();
            if (isset($definitions[$definition->name])) {
                throw new \LogicException('Duplicate tool: ' . $definition->name);
            }
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }
}
