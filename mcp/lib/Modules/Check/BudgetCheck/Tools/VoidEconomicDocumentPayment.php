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

final class VoidEconomicDocumentPayment implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckEconomicDocuments $documents) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_void_economic_document_payment', 'edit',
            'Void one recorded documentary payment with a reason and preserve its history. Treasury and the ledger keep their current entries.',
            EconomicDocumentSchema::DOCUMENT + [
                'paymentId' => ['type' => 'integer', 'minimum' => 1],
                'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500, 'pattern' => '\\S'],
            ],
            ['workspaceId', 'documentId', 'paymentId', 'reason'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->documents->voidPaymentSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->documents->voidPaymentSnapshot(...),
            $this->documents->voidPayment(...), $this->documents->authorizePayment(...), BudgetCheckEconomicDocuments::paymentReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
