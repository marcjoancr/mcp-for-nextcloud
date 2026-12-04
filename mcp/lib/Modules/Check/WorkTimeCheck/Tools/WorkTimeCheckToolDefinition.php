<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;

final class WorkTimeCheckToolDefinition {
    public static function build(string $name, string $description, array $properties = [], string $operation = 'read', array $required = []): ToolDefinition {
        if ($operation !== 'read') {
            $properties[PlanState::ARGUMENT] = PlanState::property();
            $properties['operation_id'] = OperationJournal::property();
        }
        $schema = [
            'type' => 'object',
            'properties' => $properties + ($operation === 'read' ? [
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
            ] : []),
            'additionalProperties' => false,
        ];
        if ($required !== []) {
            $schema['required'] = $required;
        }
        return new ToolDefinition(
            $name,
            'worktimecheck',
            $operation,
            $description,
            $schema,
            'arbeitszeitcheck',
        );
    }
}
