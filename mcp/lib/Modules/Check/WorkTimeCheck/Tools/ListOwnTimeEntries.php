<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Reading\WorkTimeCheckReader;

final class ListOwnTimeEntries implements Tool {
    public function __construct(private WorkTimeCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return WorkTimeCheckToolDefinition::build(
            'worktimecheck_list_own_time_entries',
            'List your own WorkTimeCheck time entries in bounded pages. Includes only basic time, status and description fields.',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->listOwnTimeEntries($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
