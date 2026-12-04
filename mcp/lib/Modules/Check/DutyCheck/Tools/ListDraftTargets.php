<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\DutyCheck\Reading\DutyCheckReader;

final class ListDraftTargets implements Tool {
    public function __construct(private DutyCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return DutyCheckToolDefinition::listDraftTargets();
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->listDraftTargets($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
