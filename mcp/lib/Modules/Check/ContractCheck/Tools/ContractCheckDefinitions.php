<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ContractCheckDefinitions {
    public const TYPES = ['rent', 'leasing', 'service', 'insurance', 'maintenance', 'grant', 'employment_related', 'other'];

    public static function build(string $name, string $operation, string $description, array $properties, array $required = []): ToolDefinition {
        return CheckToolDefinition::build('contractcheck', $name, $operation, $description, $properties, $required);
    }

    public static function buildWithTasksGrant(string $name, string $description, array $properties, array $required): ToolDefinition {
        return CheckToolDefinition::build('contractcheck', $name, 'read', $description, $properties, $required,
            ['tasks' => ['create']], 'tasks');
    }

    public static function buildWithFilesGrant(string $name, string $description, array $properties, array $required): ToolDefinition {
        $definition = self::build($name, 'read', $description, $properties, $required);
        return new ToolDefinition($definition->name, $definition->module, $definition->operation,
            $definition->description, $definition->inputSchema, $definition->app,
            grantAllOf: ['files' => ['read']]);
    }

    public static function listProperties(): array {
        return [
            'search' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            'status' => ['type' => 'string', 'enum' => ['draft', 'active', 'terminated', 'expired', 'archived']],
            'type' => ['type' => 'string', 'enum' => self::TYPES],
            'partnerId' => ['type' => 'integer', 'minimum' => 1],
            'deadlineKind' => ['type' => 'string', 'enum' => ['notice', 'renewal', 'termEnd']],
            'deadlineFrom' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
            'deadlineTo' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
        ];
    }
}
