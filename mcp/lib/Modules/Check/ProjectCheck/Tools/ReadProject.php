<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);
namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;
use OCA\Mcp\Mcp\Tools\{Tool,ToolContext,ToolDefinition};
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Modules\Check\ProjectCheck\Reading\ProjectCheckReader;
final class ReadProject implements Tool {
    public function __construct(private ProjectCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_read_project',
            'read',
            'Read an accessible project, its budget summary, and the status transitions permitted by ProjectCheck.',
            ['projectId' => ['type' => 'integer', 'minimum' => 1]],
            ['projectId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->readProject($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
