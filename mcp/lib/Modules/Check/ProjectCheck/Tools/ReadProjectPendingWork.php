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
use OCA\Mcp\Modules\Check\Reading\ProjectPendingWork;

final class ReadProjectPendingWork implements Tool {
    public function __construct(private ProjectPendingWork $report) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_read_project_pending_work', 'read',
            'Read follow-up for an exact ProjectCheck project and its visible linked BudgetCheck workspace. Includes commercial price gaps, outstanding document amounts, expense allocation reviews and a separate page of open expected receipts. Sources can be unavailable independently.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'documentsAfterId' => ['type' => 'integer', 'minimum' => 0],
                'documentsLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                'receiptsAfterId' => ['type' => 'integer', 'minimum' => 0],
                'receiptsLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
            ],
            ['projectId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->report->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
