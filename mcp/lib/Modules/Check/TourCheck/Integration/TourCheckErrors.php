<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Integration;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

final class TourCheckErrors {
    public static function run(Closure $operation): mixed {
        try {
            return $operation();
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\TourCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
    }
}
