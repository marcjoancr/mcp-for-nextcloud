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
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckEconomicDocuments;
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\EconomicDocumentSchema;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

/** Confirm a source document and one split-reference allocation atomically. */
final class IntakeEconomicDocumentWithExpenseSplit implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckEconomicDocuments $documents) {}

    public static function definition(): ToolDefinition {
        $schema = EconomicDocumentSchema::CREATE + EconomicDocumentSchema::INTAKE_ALLOCATION;
        $schema['direction'] = ['type' => 'string', 'enum' => ['expense']];
        $schema['expectedSourceFileEtag'] = ['type' => 'string', 'minLength' => 1, 'maxLength' => 255];
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_intake_economic_document_with_expense_split',
            'create',
            'Review and record an existing Files original as an economic document, then associate one exact submitted line with a reviewed share of an existing booked expense. The intake and reference commit together; no expense or cash movement is created.',
            $schema,
            ['workspaceId', 'counterpartyPayeeId', 'direction', 'requestKey', 'sourceFileId', 'expectedSourceFileEtag', 'lines', 'linePosition',
                'expenseWorkspaceId', 'transactionId', 'splitId', 'splitAllocationId', 'amountMinor', 'allocationRequestKey'],
            ['files' => ['read'], 'budgetcheck' => ['edit']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(
            self::definition(), $arguments, $context->userId, $this->documents->intakeAllocationSnapshot(...),
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->documents->intakeAllocationSnapshot(...),
            $this->documents->intakeAllocation(...),
            $this->documents->authorizeIntakeAllocation(...),
            BudgetCheckEconomicDocuments::intakeAllocationReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
