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
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\BudgetCheckStatements;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\StatementSchema;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ConfirmStatementReconciliation implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckStatements $statements) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_confirm_statement_reconciliation', 'edit',
            'Review exact row and cash event IDs selected on a statement page. Confirmation links existing events and keeps all unmatched differences for review.',
            StatementSchema::IMPORT_TARGET + TreasurySchema::PAGE + ['selections' => StatementSchema::SELECTIONS],
            ['workspaceId', 'importId', 'selections'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->statements->reconciliationSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->statements->reconciliationSnapshot(...),
            $this->statements->applyReconciliation(...), $this->statements->authorizeReconciliation(...), BudgetCheckStatements::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
