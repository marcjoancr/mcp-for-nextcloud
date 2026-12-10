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
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckEconomicDocuments;
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\EconomicDocumentSchema;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class LinkEconomicDocumentExpense implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckEconomicDocuments $documents) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_link_economic_document_expense', 'edit',
            'Allocate one document line amount to an existing authorized booked expense split share. Review exact capacities and the existing destination identity.',
            EconomicDocumentSchema::ALLOCATION,
            ['workspaceId', 'documentId', 'lineId', 'expenseWorkspaceId', 'transactionId', 'splitId', 'splitAllocationId', 'amountMinor', 'requestKey'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->documents->allocationSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->documents->allocationSnapshot(...),
            $this->documents->allocate(...), $this->documents->authorizeAllocation(...), BudgetCheckEconomicDocuments::allocationReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
