<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Writing\WorkTimeCheckCorrections;

final class RequestOwnTimeEntryCorrection implements WriteTool {
    public function __construct(private WorkTimeCheckCorrections $corrections) {}

    public static function definition(): ToolDefinition {
        return WorkTimeCheckToolDefinition::requestOwnTimeEntryCorrection();
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->corrections->preview(self::definition(), $arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->corrections->execute(self::definition(), $arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
