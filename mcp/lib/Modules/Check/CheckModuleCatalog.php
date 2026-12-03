<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check;

use OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckModule;
use OCA\Mcp\Modules\Check\ProjectCheck\ProjectCheckModule;
use OCA\Mcp\Modules\Check\ContractCheck\ContractCheckModule;
use OCA\Mcp\Modules\Check\InventoryCheck\InventoryCheckModule;
use OCA\Mcp\Modules\Check\BudgetCheck\BudgetCheckModule;
use OCA\Mcp\Modules\Check\DutyCheck\DutyCheckModule;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckModule;
use OCA\Mcp\Modules\Check\TicketCheck\TicketCheckModule;
use OCA\Mcp\Modules\Check\WorkTimeCheck\WorkTimeCheckModule;
use OCA\Mcp\Modules\Check\MaintenanceCheck\MaintenanceCheckModule;

final class CheckModuleCatalog {
    /** Check app modules in tools/list order. */
    public const MODULES = [
        CustomerCheckModule::class,
        ProjectCheckModule::class,
        ContractCheckModule::class,
        InventoryCheckModule::class,
        BudgetCheckModule::class,
        MaintenanceCheckModule::class,
        WorkTimeCheckModule::class,
        TicketCheckModule::class,
        ExpenseCheckModule::class,
        DutyCheckModule::class,
    ];
}
