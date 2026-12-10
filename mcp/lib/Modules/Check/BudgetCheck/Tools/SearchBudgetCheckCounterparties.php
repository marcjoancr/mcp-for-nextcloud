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
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckCounterparties;
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\EconomicDocumentSchema;
use OCA\Mcp\Mcp\Tools\Tool;

final class SearchBudgetCheckCounterparties implements Tool {
    public function __construct(private BudgetCheckCounterparties $counterparties) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_search_counterparties',
            'Search the active native counterparties in a BudgetCheck workspace. Use these IDs for suppliers, customers and collectors on economic documents.',
            [
                'workspaceId' => EconomicDocumentSchema::ID,
                'query' => ['type' => 'string', 'maxLength' => 180],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
            ],
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->counterparties->search($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
