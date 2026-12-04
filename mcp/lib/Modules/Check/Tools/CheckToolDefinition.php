<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Tools;

use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class CheckToolDefinition {
    public static function build(
        string $app,
        string $name,
        string $operation,
        string $description,
        array $properties,
        array $required,
        array $grantAllOf = [],
        ?string $additionalApp = null,
    ): ToolDefinition {
        if ($operation !== 'read') {
            $properties[PlanState::ARGUMENT] = PlanState::property();
            $properties['operation_id'] = OperationJournal::property();
        }
        $schema = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        return new ToolDefinition($name, $app, $operation, $description, $schema, $additionalApp ?? $app, grantAllOf: $grantAllOf);
    }
}
