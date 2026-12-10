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
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\StatementSchema;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ImportTreasuryStatement implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckStatements $statements) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_import_treasury_statement', 'create',
            'Review and import an accessible Nextcloud CSV with explicit columns and exact locale mapping. The import preserves unmatched rows and does not add cash events.',
            StatementSchema::IMPORT,
            ['workspaceId', 'accountId', 'fileId', 'mapping'],
            ['files' => ['read']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->statements->importSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->statements->importSnapshot(...),
            $this->statements->applyImport(...), $this->statements->authorizeImport(...), BudgetCheckStatements::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
