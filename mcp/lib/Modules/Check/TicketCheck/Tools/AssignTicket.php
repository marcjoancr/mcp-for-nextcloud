<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\TicketCheck\Writing\TicketCheckAssignments;

final class AssignTicket implements WriteTool {
    public function __construct(private TicketCheckAssignments $assignments) {}

    public static function definition(): ToolDefinition {
        return TicketCheckToolDefinition::assignTicket();
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->assignments->preview(self::definition(), $arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->assignments->execute(self::definition(), $arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
