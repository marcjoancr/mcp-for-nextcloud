<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Mcp\Diagnostics;

use OCA\Mcp\Mcp\Protocol\ProtocolMetadata;
use OCA\Mcp\Mcp\Tools\Discovery\ToolPublication;

final class StatusTool {
    /** @return array<string, mixed> */
    public static function definition(): array {
        return ToolPublication::present([
            'name' => ProtocolMetadata::TOOL,
            'description' => 'Reports the installed MCP version and why Check tools are available to this connection. Optionally reads the saved state of one Check operation on this connection. Does not read business records.',
            'module' => 'status',
            'operation' => 'read',
            'inputSchema' => ['type' => 'object', 'properties' => [
                'check_operation_id' => ['type' => 'string', 'pattern' => '^[0-9a-f]{32}\.[0-9]{1,12}\.[0-9a-f]{64}$'],
            ], 'additionalProperties' => false],
        ]);
    }
}
