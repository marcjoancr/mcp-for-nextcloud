<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ProjectCheckDefinitions {
    public static function build(string $name, string $operation, string $description, array $properties, array $required = []): ToolDefinition {
        return CheckToolDefinition::build('projectcheck', $name, $operation, $description, $properties, $required);
    }
}
