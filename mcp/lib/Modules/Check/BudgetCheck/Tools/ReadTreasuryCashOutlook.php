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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\BudgetCheckCashCommitments;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;

final class ReadTreasuryCashOutlook implements Tool {
    public function __construct(private BudgetCheckCashCommitments $cash) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_treasury_cash_outlook',
            'Read the workspace common-account recorded cash and explicitly scheduled open receipts and payments. Future projections require complete date and page coverage. The outlook does not combine sales, accrual forecasts, or cash in personal accounts.',
            ['workspaceId' => TreasurySchema::ID] + TreasurySchema::PAGE,
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->cash->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
