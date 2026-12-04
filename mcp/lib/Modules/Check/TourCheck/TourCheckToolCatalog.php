<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\TourCheck\Tools\ReadRoundSummary;
use OCA\Mcp\Modules\Check\TourCheck\Tools\PrepareIncident;
use OCA\Mcp\Modules\Check\TourCheck\Tools\CreateIncident;

final class TourCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ReadRoundSummary::class, PrepareIncident::class, CreateIncident::class];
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
}
