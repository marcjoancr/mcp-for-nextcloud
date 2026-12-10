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
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\BudgetCheckTreasury;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;
use OCA\Mcp\Mcp\Tools\Tool;

final class ReadTreasuryAccount implements Tool {
    public function __construct(private BudgetCheckTreasury $treasury) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_treasury_account',
            'Read an authorized BudgetCheck account with its dated declared opening, calculated amount, and reconciliation status.',
            TreasurySchema::ACCOUNT,
            ['workspaceId', 'accountId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->treasury->readAccount($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
