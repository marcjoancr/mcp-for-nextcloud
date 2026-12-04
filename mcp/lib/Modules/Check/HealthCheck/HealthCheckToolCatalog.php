<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\HealthCheck\Tools\ReadAlertStatus;
use OCA\Mcp\Modules\Check\HealthCheck\Tools\ListAlertFingerprints;
use OCA\Mcp\Modules\Check\HealthCheck\Tools\MuteAlertTemporarily;

final class HealthCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ReadAlertStatus::class, ListAlertFingerprints::class, MuteAlertTemporarily::class];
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
