<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\{Tool, ToolContext, ToolDefinition};
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Modules\Check\ProjectCheck\Reading\ProjectCheckReader;

final class ListProjectTimeEntries implements Tool {
    public function __construct(private ProjectCheckReader $reader) {}
    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build('projectcheck_list_project_time_entries', 'read', 'List time entries for a project when native team visibility permits, within a date range of up to one year.', [
            'projectId' => ['type' => 'integer', 'minimum' => 1],
            'from' => ['type' => 'string', 'format' => 'date'],
            'to' => ['type' => 'string', 'format' => 'date'],
            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
        ], ['projectId', 'from', 'to']);
    }
    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->listProjectTimeEntries($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
