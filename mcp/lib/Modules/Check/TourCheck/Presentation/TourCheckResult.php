<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Presentation;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;

final class TourCheckResult {
    /** @param array<string, mixed> $data */
    public static function structured(array $data): array {
        if (array_key_exists('round', $data)) {
            $data = ['round' => $data['round']];
        }
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
