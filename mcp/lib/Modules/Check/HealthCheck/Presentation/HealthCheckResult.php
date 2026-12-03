<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Presentation;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;

final class HealthCheckResult {
    /** @param array<string, mixed> $status */
    public static function structured(array $status): array {
        $data = ['status' => $status];
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
