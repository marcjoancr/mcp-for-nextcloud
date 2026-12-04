<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Presentation;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;

final class AudioCheckResult {
    public static function playlist(array $native): array {
        return [
            'id' => $native['id'],
            'name' => $native['name'],
            'isPinned' => $native['isPinned'],
        ];
    }

    public static function structured(array $data): array {
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
