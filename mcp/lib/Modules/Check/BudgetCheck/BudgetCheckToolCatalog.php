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
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadForecast;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadProjectSummary;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadProjectOperations;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateTransaction;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AttachTransactionReceipt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateWorkspace;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListCategories;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateCategory;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListWorkspaceMembers;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AddWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveWorkspaceMember;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListRecurringRules;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\AddWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RemoveWorkspaceGroup;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateRecurringExpense;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateRecurringExpense;

use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ListInternalDebts;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReadInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalDebt;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\RecordInternalSettlement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\ReverseInternalSettlement;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CancelInternalDebt;

final class BudgetCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [
            ListWorkspaces::class,
            ListTransactions::class,
            ReadMonthlySummary::class,
            ReadForecast::class,
            ReadProjectSummary::class,
            ReadProjectOperations::class,
            CreateMonthlyTarget::class,
            CreateTransaction::class,
            UpdateTransaction::class,
            AttachTransactionReceipt::class,
            ListCategories::class,
            CreateWorkspace::class,
            CreateCategory::class,
            ListWorkspaceMembers::class,
            AddWorkspaceMember::class,
            UpdateWorkspaceMember::class,
            RemoveWorkspaceMember::class,
            AddWorkspaceGroup::class,
            UpdateWorkspaceGroup::class,
            RemoveWorkspaceGroup::class,
            ListRecurringRules::class,
            CreateRecurringExpense::class,
            UpdateRecurringExpense::class,
            ListInternalDebts::class,
            ReadInternalDebt::class,
            RecordInternalDebt::class,
            RecordInternalSettlement::class,
            ReverseInternalSettlement::class,
            CancelInternalDebt::class,
        ];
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
