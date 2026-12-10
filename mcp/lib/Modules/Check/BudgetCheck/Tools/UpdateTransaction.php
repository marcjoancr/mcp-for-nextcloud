<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTransactions;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class UpdateTransaction implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTransactions $transactions) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('budgetcheck', 'budgetcheck_update_transaction', 'edit',
            'Correct fields accepted by the native BudgetCheck transaction service after confirmation and optimistic version validation.', [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'transactionId' => ['type' => 'integer', 'minimum' => 1],
                'version' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Version returned by BudgetCheck transaction search.'],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
                'notes' => ['type' => 'string', 'maxLength' => 4000],
                'amountMinor' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999999999999],
                'categoryId' => ['type' => 'integer', 'minimum' => 1],
                'direction' => ['type' => 'string', 'enum' => ['income', 'expense']],
                'bookingDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'isSpecial' => ['type' => 'boolean'],
                'externalRef' => ['type' => 'string', 'maxLength' => 128],
                'payeeId' => ['type' => 'integer', 'minimum' => 1],
                'payeeName' => ['type' => 'string', 'maxLength' => 180],
                'bookingStatusId' => ['type' => ['integer', 'null'], 'minimum' => 1],
                'entryAmountBasis' => ['type' => 'string', 'enum' => ['simple', 'net', 'gross']],
                'vatRateBp' => ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 10000],
            ], ['workspaceId', 'transactionId', 'version']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->transactions->snapshotUpdate(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->transactions->snapshotUpdate(...), $this->transactions->applyUpdate(...), $this->transactions->authorize(...), $this->transactions->references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
