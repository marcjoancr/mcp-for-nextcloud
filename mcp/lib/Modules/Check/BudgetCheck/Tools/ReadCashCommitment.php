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

final class ReadCashCommitment implements Tool {
    public function __construct(private BudgetCheckCashCommitments $cash) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_cash_commitment',
            'Read one exact expected receipt or payment and its native change history, including any independently recorded cash event used to resolve it.',
            ['workspaceId' => TreasurySchema::ID, 'commitmentId' => TreasurySchema::ID],
            ['workspaceId', 'commitmentId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->cash->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
