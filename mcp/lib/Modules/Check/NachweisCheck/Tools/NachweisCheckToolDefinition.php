<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class NachweisCheckToolDefinition {
	public static function build(string $name, string $description, array $properties, array $required): ToolDefinition {
		$schema = [
			'type' => 'object',
			'properties' => $properties,
			'required' => $required,
			'additionalProperties' => false,
		];
		return new ToolDefinition($name, 'nachweischeck', 'read', $description, $schema, 'nachweischeck');
	}
}
