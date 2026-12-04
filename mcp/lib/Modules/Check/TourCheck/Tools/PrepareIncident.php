<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\TourCheck\Reading\TourCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class PrepareIncident implements Tool {
    public function __construct(private TourCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'tourcheck', 'tourcheck_prepare_incident', 'read',
            'Prepare an incident report for an authorized TourCheck site and optional round for submission in TourCheck.',
            [
                'siteId' => ['type' => 'integer', 'minimum' => 1],
                'roundId' => ['type' => 'integer', 'minimum' => 1],
                'category' => ['type' => 'string', 'enum' => ['security', 'damage', 'safety', 'maintenance', 'customer', 'threshold', 'checklist', 'other']],
                'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                'note' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000],
            ],
            ['siteId', 'category', 'severity', 'note'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->prepareIncident($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
