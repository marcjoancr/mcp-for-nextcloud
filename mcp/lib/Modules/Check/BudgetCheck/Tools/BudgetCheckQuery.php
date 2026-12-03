<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class BudgetCheckQuery {
    public static function definition(string $name, string $description, array $properties, array $required): ToolDefinition {
        $schema = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        return new ToolDefinition($name, 'budgetcheck', 'read', $description, $schema, 'budgetcheck');
    }

    public static function workspaceId(): array {
        return ['type' => 'integer', 'minimum' => 1];
    }

    public static function page(): array {
        return [
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
        ];
    }
}
