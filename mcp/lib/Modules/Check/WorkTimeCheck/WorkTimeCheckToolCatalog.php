<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck;

use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\ListOwnTimeEntries;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\ListOwnAbsences;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\CompareOwnDutyAbsences;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\RequestOwnManualEntry;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\RequestOwnAbsence;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Tools\RequestOwnTimeEntryCorrection;

final class WorkTimeCheckToolCatalog {
    public static function classes(): array {
        return [ListOwnTimeEntries::class, ListOwnAbsences::class, CompareOwnDutyAbsences::class, RequestOwnManualEntry::class,
            RequestOwnAbsence::class, RequestOwnTimeEntryCorrection::class];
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
