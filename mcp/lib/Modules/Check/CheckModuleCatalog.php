<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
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
use OCA\Mcp\Modules\Check\CareCheck\CareCheckModule;
use OCA\Mcp\Modules\Check\SnackCheck\SnackCheckModule;
use OCA\Mcp\Modules\Check\TourCheck\TourCheckModule;
use OCA\Mcp\Modules\Check\HomeCheck\HomeCheckModule;
use OCA\Mcp\Modules\Check\AudioCheck\AudioCheckModule;
use OCA\Mcp\Modules\Check\SurveyCheck\SurveyCheckModule;
use OCA\Mcp\Modules\Check\HealthCheck\HealthCheckModule;
use OCA\Mcp\Modules\Check\KanzleiCheck\KanzleiCheckModule;
use OCA\Mcp\Modules\Check\BookingCheck\BookingCheckModule;
use OCA\Mcp\Modules\Check\NachweisCheck\NachweisCheckModule;
use OCA\Mcp\Modules\Check\DutyCheck\DutyCheckModule;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckModule;
use OCA\Mcp\Modules\Check\TicketCheck\TicketCheckModule;
use OCA\Mcp\Modules\Check\DefectCheck\DefectCheckModule;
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
        DefectCheckModule::class,
        ExpenseCheckModule::class,
        DutyCheckModule::class,
        NachweisCheckModule::class,
        BookingCheckModule::class,
        KanzleiCheckModule::class,
        HealthCheckModule::class,
        SurveyCheckModule::class,
        AudioCheckModule::class,
        HomeCheckModule::class,
        TourCheckModule::class,
        SnackCheckModule::class,
        CareCheckModule::class,
    ];
}
