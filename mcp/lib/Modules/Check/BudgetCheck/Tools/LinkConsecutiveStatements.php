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
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\BudgetCheckStatements;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class LinkConsecutiveStatements implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckStatements $statements) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_link_consecutive_statements', 'edit',
            'Review both exact statement IDs and their closing balances. Use the reconciled prior close as the opening balance for the next statement on the same account. Existing rows and cash events are preserved.',
            ['workspaceId' => TreasurySchema::ID, 'priorImportId' => TreasurySchema::ID, 'currentImportId' => TreasurySchema::ID],
            ['workspaceId', 'priorImportId', 'currentImportId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->statements->chainSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->statements->chainSnapshot(...),
            $this->statements->applyChain(...), $this->statements->authorizeChain(...), BudgetCheckStatements::chainReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
