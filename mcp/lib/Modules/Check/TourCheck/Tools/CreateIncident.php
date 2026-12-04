<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Modules\Check\TourCheck\Writing\TourCheckIncidentSubmission;

final class CreateIncident implements WriteTool {
    public function __construct(private TourCheckIncidentSubmission $submission) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'tourcheck', 'tourcheck_create_incident', 'create',
            'Submit and open a TourCheck incident after confirmation. The native app adds it to its compliance journal and triggers configured Flow rules; critical severity also sends the native supervisor alert. A lost result can remain uncertain, and this tool will never repeat the native submission.',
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

    public function preview(array $arguments, ToolContext $context): array {
        return $this->submission->plan($arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->submission->execute($arguments, $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
