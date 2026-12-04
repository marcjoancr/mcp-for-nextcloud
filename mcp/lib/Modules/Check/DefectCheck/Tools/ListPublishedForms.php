<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\DefectCheck\Reading\DefectCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListPublishedForms implements Tool {
    public function __construct(private DefectCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('defectcheck', 'defectcheck_list_published_forms', 'read',
            'List a page of enabled, published DefectCheck forms for a native DefectCheck administrator.',
            ['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000]], [],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->listForms($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
