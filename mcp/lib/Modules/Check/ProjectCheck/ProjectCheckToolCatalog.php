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
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\SearchProjects;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateProject;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ChangeProjectStatus;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\SearchCustomers;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\CreateCustomer;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\UpdateProjectBudget;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ListProjectTimeEntries;

final class ProjectCheckToolCatalog {
    /** @return list<class-string> */
    public static function classes(): array {
        return [
            SearchProjects::class,
            ReadProject::class,
            ListOwnTimeEntries::class,
            CreateOwnTimeEntry::class,
            UpdateOwnTimeEntry::class,
            CreateProject::class,
            ChangeProjectStatus::class,
            SearchCustomers::class,
            CreateCustomer::class,
            UpdateProjectBudget::class,
            ListProjectTimeEntries::class,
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
