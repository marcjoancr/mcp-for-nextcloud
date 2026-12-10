<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Workflows\InvoiceIntakeWorkflow;
use OCA\Mcp\Modules\Check\Workflows\WorkflowSteps;
use OCA\Mcp\Modules\Files\Tools\InitUploadTransfer;

final class PlanInvoiceIntake implements Tool {
    public function __construct(private InvoiceIntakeWorkflow $workflow) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_plan_invoice_intake',
            'Plan or resume an invoice intake in reviewed stages. First archive the original through a resumable Files transfer. Then confirm registration and allocation against one existing booked expense share. Resume using the original upload or intake receipt.',
            [
                'upload' => WorkflowSteps::input(InitUploadTransfer::definition()),
                'intake' => WorkflowSteps::input(IntakeEconomicDocumentWithExpenseSplit::definition(), ['sourceFileId', 'expectedSourceFileEtag']),
                'uploadId' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                'intakeOperationId' => WorkflowSteps::operationId(),
            ],
            ['upload', 'intake'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->workflow->plan($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
