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

final class ListTreasuryAccounts implements Tool {
    public function __construct(private BudgetCheckTreasury $treasury) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_list_treasury_accounts',
            'List native accounts and their declared opening amounts in a BudgetCheck workspace the current user can access.',
            ['workspaceId' => TreasurySchema::ID] + TreasurySchema::PAGE,
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->treasury->listAccounts($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
