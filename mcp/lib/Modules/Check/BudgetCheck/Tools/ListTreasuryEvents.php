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

final class ListTreasuryEvents implements Tool {
    public function __construct(private BudgetCheckTreasury $treasury) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_list_treasury_events',
            'List registered treasury events for one authorized account in native ID order. Use nextAfterId to read later pages.',
            TreasurySchema::ACCOUNT + TreasurySchema::PAGE,
            ['workspaceId', 'accountId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->treasury->listEvents($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
