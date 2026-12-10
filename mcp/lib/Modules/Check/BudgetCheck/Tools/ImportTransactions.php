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
use OCA\Mcp\Modules\Check\BudgetCheck\Import\BudgetCheckTransactionImport;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

/** Imports reviewed booked transactions from a user-visible CSV or JSON file. */
final class ImportTransactions implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTransactionImport $import) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_import_transactions', 'create',
            'Simulate and apply a CSV or JSON import of booked BudgetCheck transactions, or correct existing transactions. Imports require stable externalRef values; corrections require transactionId, matching externalRef, expected version and show before/after differences. Any invalid row or conflict blocks the complete operation.',
            [
                'mode' => ['type' => 'string', 'enum' => ['import', 'correct'], 'description' => 'Use correct only when intentionally applying mapped changes to existing rows.'],
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'fileId' => ['type' => 'integer', 'minimum' => 1],
                'format' => ['type' => 'string', 'enum' => ['csv', 'json']],
                'mapping' => [
                    'type' => 'array', 'minItems' => 3, 'maxItems' => 9,
                    'description' => 'Import mode maps direction, bookingDate, amountMinor, title, categoryId, stable externalRef and optional notes. Correct mode maps transactionId, expected version, matching externalRef and at least one editable transaction field. Amounts are positive integer minor currency units.',
                    'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['source', 'target'], 'properties' => [
                        'source' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200],
                        'target' => ['type' => 'string', 'enum' => ['transactionId', 'version', 'direction', 'bookingDate', 'amountMinor', 'title', 'notes', 'categoryId', 'externalRef']],
                    ]],
                ],
            ],
            ['mode', 'workspaceId', 'fileId', 'format', 'mapping'],
            ['files' => ['read'], 'budgetcheck' => ['edit']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->import->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->import->snapshot(...), $this->import->apply(...), $this->import->authorize(...),
            BudgetCheckTransactionImport::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
