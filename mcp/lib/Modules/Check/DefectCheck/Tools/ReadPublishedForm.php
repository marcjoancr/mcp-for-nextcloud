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

final class ReadPublishedForm implements Tool {
    public function __construct(private DefectCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('defectcheck', 'defectcheck_read_published_form', 'read',
            'Read the field keys, types and current schema revision of an enabled, published DefectCheck form.',
            ['slug' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120]], ['slug'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->readForm($arguments['slug'], $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
