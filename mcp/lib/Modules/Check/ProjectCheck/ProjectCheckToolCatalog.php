<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck;

use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateOwnTimeEntry;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\UpdateOwnTimeEntry;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ListOwnTimeEntries;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ReadProject;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ReadProjectPendingWork;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\SearchProjects;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ListProjectsWithoutCommercialPrice;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateProject;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateInternalProject;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ChangeProjectStatus;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\SearchCustomers;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateCustomer;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateCustomerProject;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\UpdateProjectBudget;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\UpdateProject;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\UpdateProjectCommercialPrice;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ListProjectTimeEntries;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ListProjectTeam;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ChangeProjectTeam;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ReadProjectMemberRates;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\AppendProjectMemberRate;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ChangeTimeEntryBillingStatus;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ChangeTimeEntryBillingBatch;

final class ProjectCheckToolCatalog {
    /** @return list<class-string> */
    public static function classes(): array {
        return [
            SearchProjects::class,
            ListProjectsWithoutCommercialPrice::class,
            ReadProject::class,
            ReadProjectPendingWork::class,
            ListOwnTimeEntries::class,
            CreateOwnTimeEntry::class,
            UpdateOwnTimeEntry::class,
            CreateProject::class,
            CreateInternalProject::class,
            ChangeProjectStatus::class,
            SearchCustomers::class,
            CreateCustomer::class,
            CreateCustomerProject::class,
            UpdateProjectBudget::class,
            UpdateProject::class,
            UpdateProjectCommercialPrice::class,
            ListProjectTimeEntries::class,
            ListProjectTeam::class,
            ChangeProjectTeam::class,
            ReadProjectMemberRates::class,
            AppendProjectMemberRate::class, ChangeTimeEntryBillingStatus::class, ChangeTimeEntryBillingBatch::class,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $class) {
            $definition = $class::definition();
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }

    /** @return array<string, mixed> */
    public static function definition(string $name): array {
        return self::definitions()[$name] ?? [];
    }
}
