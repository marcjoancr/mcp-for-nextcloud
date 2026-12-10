<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);
namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ProjectCheck\Reading\ProjectCheckReader;

final class ListProjectsWithoutCommercialPrice implements Tool {
    public function __construct(private ProjectCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_list_projects_without_commercial_price', 'read',
            'List authorized external projects whose native commercial price is unknown. Explicit free prices and internal projects are not missing quotes.',
            ['afterId' => ['type' => 'integer', 'minimum' => 0], 'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100]],
            [],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->reader->listWithoutCommercialPrice($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
