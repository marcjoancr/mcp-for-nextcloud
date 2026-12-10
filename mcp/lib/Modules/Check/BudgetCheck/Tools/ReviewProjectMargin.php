<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Reports\ProjectMarginReview;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReviewProjectMargin implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectMarginReview $review) {}

    public static function definition(): ToolDefinition {
        $id = ['type' => 'integer', 'minimum' => 1];
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_review_project_margin', 'edit',
            'Review and attest a completed linked project period covering all booked project revenue, expenses and team time. Map every time entry once to its actual booked labor expense. This review records no cash movement and needs fresh approval after source changes.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(), 'projectId' => $id,
                'yearMonth' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$'],
                'statement' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500, 'description' => 'Describe the evidence for project attribution, complete period coverage and actual labor expenses.'],
                'laborAssignments' => ['type' => 'array', 'maxItems' => 100, 'items' => [
                    'type' => 'object',
                    'properties' => [
                        'expenseId' => $id,
                        'timeEntryIds' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => $id],
                    ],
                    'required' => ['expenseId', 'timeEntryIds'],
                    'additionalProperties' => false,
                ]],
            ],
            ['workspaceId', 'projectId', 'yearMonth', 'statement', 'laborAssignments'],
            ['projectcheck' => ['read', 'edit']],
            'projectcheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->review->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->review->snapshot(...), $this->review->apply(...),
            $this->review->authorize(...), ProjectMarginReview::references(...),
        );
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
