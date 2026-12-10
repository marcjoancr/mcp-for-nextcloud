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

final class RecordEconomicDocumentPayment implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckEconomicDocuments $documents) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_record_economic_document_payment', 'edit',
            'Record a documentary partial or final payment with a known date if available. Optionally reference an existing matching Treasury event.',
            EconomicDocumentSchema::PAYMENT,
            ['workspaceId', 'documentId', 'amountMinor', 'requestKey'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->documents->paymentSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->documents->paymentSnapshot(...),
            $this->documents->pay(...), $this->documents->authorizeDocument(...), BudgetCheckEconomicDocuments::paymentReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
