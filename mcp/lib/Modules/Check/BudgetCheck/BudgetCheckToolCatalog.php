<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListTransactions;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListWorkspaces;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadMonthlySummary;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateMonthlyTarget;

final class BudgetCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListWorkspaces::class, ListTransactions::class, ReadMonthlySummary::class, CreateMonthlyTarget::class];
    }

    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $class) {
            $definition = $class::definition();
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }
}
