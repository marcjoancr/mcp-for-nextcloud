<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\DefectCheck\Writing\DefectCheckSubmissions;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class SubmitReport implements WriteTool {
    public function __construct(private DefectCheckSubmissions $reports) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('defectcheck', 'defectcheck_submit_report', 'create',
            'Submit an anonymous native DefectCheck report to a published form and create its linked TicketCheck ticket after confirmation. Use the current form schema and only supported fields.',
            [
                'slug' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                'schemaVersion' => ['type' => 'integer', 'minimum' => 1],
                'answers' => ['type' => 'array', 'maxItems' => 50, 'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['key', 'value'],
                    'properties' => [
                        'key' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'value' => ['type' => ['string', 'boolean', 'number', 'array'], 'maxLength' => 5000,
                            'maxItems' => 50, 'items' => ['type' => 'string', 'maxLength' => 500]],
                    ],
                ]],
            ],
            ['slug', 'schemaVersion', 'answers'], ['ticketcheck' => ['create']], 'ticketcheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->reports->preview($arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reports->execute($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
