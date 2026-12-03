<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class MaintenanceCheckToolDefinition {
    public static function build(string $name, string $description, array $properties = []): ToolDefinition {
        $schema = [
            'type' => 'object',
            'properties' => $properties + self::paging(),
            'additionalProperties' => false,
        ];
        return new ToolDefinition($name, 'maintenancecheck', 'read', $description, $schema, 'maintenancecheck');
    }

    public static function paging(): array {
        return [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
        ];
    }

    public static function id(string $description): array {
        return ['type' => 'integer', 'minimum' => 1, 'description' => $description];
    }
}
