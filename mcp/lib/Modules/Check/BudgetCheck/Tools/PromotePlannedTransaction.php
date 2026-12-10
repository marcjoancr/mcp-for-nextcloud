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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTransactions;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class PromotePlannedTransaction implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTransactions $transactions) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_promote_planned_transaction',
            'edit',
            'Confirm one planned recurring transaction as booked on the same ledger row after confirmation. Booking does not provide evidence of payment.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'transactionId' => ['type' => 'integer', 'minimum' => 1],
                'version' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Version returned by the transaction read or list.'],
            ],
            ['workspaceId', 'transactionId', 'version'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->transactions->snapshotPromotePlanned(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->transactions->snapshotPromotePlanned(...), $this->transactions->applyPromotePlanned(...),
            $this->transactions->authorizePromotePlanned(...), $this->transactions->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
