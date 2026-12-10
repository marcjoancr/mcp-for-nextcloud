<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Discovery;

use OCA\Mcp\Access\Policy\PolicyUnavailable;
use OCA\Mcp\Mcp\Tools\Discovery\ToolAvailability;
use OCA\Mcp\Mcp\Tools\ToolModule;
use OCA\Mcp\Modules\Check\AudioCheck\Integration\AudioCheckNativeServices;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\BudgetCheckModule;
use OCA\Mcp\Modules\Check\BudgetCheck\BudgetCheckToolCatalog;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\CareCheck\Integration\CareCheckNativeServices;
use OCA\Mcp\Modules\Check\CheckModuleCatalog;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\ContractCheckModule;
use OCA\Mcp\Modules\Check\ContractCheck\ContractCheckToolCatalog;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;
use OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckModule;
use OCA\Mcp\Modules\Check\CustomerCheck\CustomerCheckToolCatalog;
use OCA\Mcp\Modules\Check\DefectCheck\DefectCheckModule;
use OCA\Mcp\Modules\Check\DefectCheck\DefectCheckToolCatalog;
use OCA\Mcp\Modules\Check\DefectCheck\Integration\DefectCheckNativeServices;
use OCA\Mcp\Modules\Check\DutyCheck\Integration\DutyCheckNativeServices;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckModule;
use OCA\Mcp\Modules\Check\ExpenseCheck\ExpenseCheckToolCatalog;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Modules\Check\HealthCheck\HealthCheckModule;
use OCA\Mcp\Modules\Check\HealthCheck\HealthCheckToolCatalog;
use OCA\Mcp\Modules\Check\HealthCheck\Integration\HealthCheckNativeServices;
use OCA\Mcp\Modules\Check\HomeCheck\Integration\HomeCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\InventoryCheckModule;
use OCA\Mcp\Modules\Check\InventoryCheck\InventoryCheckToolCatalog;
use OCA\Mcp\Modules\Check\KanzleiCheck\Integration\KanzleiCheckNativeServices;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\ProjectCheckModule;
use OCA\Mcp\Modules\Check\ProjectCheck\ProjectCheckToolCatalog;
use OCA\Mcp\Modules\Check\SnackCheck\Integration\SnackCheckNativeServices;
use OCA\Mcp\Modules\Check\SurveyCheck\Integration\SurveyCheckNativeServices;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\WorkTimeCheckModule;
use OCA\Mcp\Modules\Check\WorkTimeCheck\WorkTimeCheckToolCatalog;

/** Explains the caller's own discovery gates without looking up workspace or resource records. */
final class CheckCapabilityReport {
    private const QUALIFIED_VERSIONS = [
        BudgetCheckNativeServices::APP => BudgetCheckNativeServices::SUPPORTED_VERSIONS,
        CustomerCheckNativeServices::APP => CustomerCheckNativeServices::SUPPORTED_VERSIONS,
        ProjectCheckNativeServices::APP => ProjectCheckNativeServices::QUALIFIED_VERSIONS,
        InventoryCheckNativeServices::APP => InventoryCheckNativeServices::QUALIFIED_VERSIONS,
        ContractCheckNativeServices::APP => ContractCheckNativeServices::QUALIFIED_VERSIONS,
        AudioCheckNativeServices::APP => [AudioCheckNativeServices::VERSION],
        BookingCheckNativeServices::APP => [BookingCheckNativeServices::VERSION],
        CareCheckNativeServices::APP => [CareCheckNativeServices::VERSION],
        DefectCheckNativeServices::APP => [DefectCheckNativeServices::VERSION],
        DutyCheckNativeServices::APP => [DutyCheckNativeServices::VERSION],
        ExpenseCheckNativeServices::APP => ExpenseCheckNativeServices::QUALIFIED_VERSIONS,
        HealthCheckNativeServices::APP => [HealthCheckNativeServices::VERSION],
        HomeCheckNativeServices::APP => [HomeCheckNativeServices::VERSION],
        KanzleiCheckNativeServices::APP => [KanzleiCheckNativeServices::VERSION],
        MaintenanceCheckNativeServices::APP => [MaintenanceCheckNativeServices::VERSION],
        NachweisCheckNativeServices::APP => [NachweisCheckNativeServices::VERSION],
        SnackCheckNativeServices::APP => [SnackCheckNativeServices::VERSION],
        SurveyCheckNativeServices::APP => [SurveyCheckNativeServices::VERSION],
        TicketCheckNativeServices::APP => TicketCheckNativeServices::QUALIFIED_VERSIONS,
        TourCheckNativeServices::APP => [TourCheckNativeServices::VERSION],
        WorkTimeCheckNativeServices::APP => [WorkTimeCheckNativeServices::VERSION],
    ];

    public function __construct(private ToolAvailability $availability) {}

    /** @param list<ToolModule> $modules @return array<string, array<string, array<string, string>>> */
    public function describe(array $modules, string $uid): array {
        $report = [];
        $versions = [];
        foreach ($modules as $module) {
            if (!in_array($module::class, CheckModuleCatalog::MODULES, true)) {
                continue;
            }
            $published = $module->definitions();
            $publishedNames = array_fill_keys(array_column($published, 'name'), true);
            $definitions = match ($module::class) {
                BudgetCheckModule::class => BudgetCheckToolCatalog::definitions(),
                ProjectCheckModule::class => ProjectCheckToolCatalog::definitions(),
                ContractCheckModule::class => ContractCheckToolCatalog::definitions(),
                InventoryCheckModule::class => InventoryCheckToolCatalog::definitions(),
                CustomerCheckModule::class => CustomerCheckToolCatalog::definitions(),
                DefectCheckModule::class => DefectCheckToolCatalog::definitions(),
                ExpenseCheckModule::class => ExpenseCheckToolCatalog::definitions(),
                HealthCheckModule::class => HealthCheckToolCatalog::definitions(),
                WorkTimeCheckModule::class => WorkTimeCheckToolCatalog::definitions(),
                default => $published,
            };
            $permitted = null;
            foreach ($definitions as $definition) {
                try {
                    $status = $this->availability->diagnosticBlock($definition, $uid);
                    if ($status === null) {
                        $requiredApps = ToolAvailability::requiredApps($definition);
                        $app = $requiredApps[0];
                        $versions[$app] ??= $this->availability->diagnosticAppVersion($app);
                        foreach ($requiredApps as $required) {
                            if (!isset(self::QUALIFIED_VERSIONS[$required])) {
                                continue;
                            }
                            $versions[$required] ??= $this->availability->diagnosticAppVersion($required);
                            $status = $this->qualifiedResult($required, $versions[$required]);
                            if ($status !== null) {
                                break;
                            }
                        }
                        if ($status === null) {
                            $permitted ??= $this->availability->permits($module, $uid);
                            $status = match (true) {
                                !$permitted => ['state' => 'native_access_or_service_required'],
                                !isset($publishedNames[$definition['name']]) => ['state' => $module instanceof BudgetCheckModule || $module instanceof InventoryCheckModule || $module instanceof ExpenseCheckModule
                                    ? $module->diagnosticNativeState($definition['name']) : 'native_extension_or_schema_required'],
                                !$this->availability->allowed($definition, $uid) => ['state' => 'connection_selection_required'],
                                default => ['state' => 'available', 'resourceAccess' => 'checked_on_call'],
                            };
                            $status += ['app' => $app, 'appVersion' => $versions[$app]];
                        }
                    }
                } catch (PolicyUnavailable) {
                    $status = ['state' => 'permission_unavailable'];
                }
                $status += ['action' => match ($status['state']) {
                    'available' => 'Use the tool on a resource this account can access.',
                    'primary_grant_required' => 'Ask an MCP administrator to grant the tool.',
                    'supplementary_grant_required' => 'Ask an MCP administrator for the listed additional permission.',
                    'connection_selection_required' => 'Select the allowed tool in this MCP connection.',
                    'app_absent' => 'Ask the administrator to install a qualified native app.',
                    'app_disabled_for_user' => 'Review the native app enablement and group settings.',
                    'version_not_qualified' => 'Review the supported native app versions.',
                    'native_schema_pending' => 'Run the qualified native app migration in a maintenance window.',
                    'native_extension_required', 'native_extension_or_schema_required' => 'Review the native companion and its migration state.',
                    'native_access_or_service_required' => 'Review the native app role and service availability.',
                    default => 'Ask the administrator to review access and retry.',
                }];
                $report[$definition['module']][$definition['name']] = $status;
            }
        }
        return $report;
    }

    /** @return array<string, string>|null */
    private function qualifiedResult(string $app, string $version): ?array {
        if (isset(self::QUALIFIED_VERSIONS[$app]) && !in_array($version, self::QUALIFIED_VERSIONS[$app], true)) {
            return ['state' => 'version_not_qualified', 'app' => $app, 'appVersion' => $version];
        }
        return null;
    }
}
