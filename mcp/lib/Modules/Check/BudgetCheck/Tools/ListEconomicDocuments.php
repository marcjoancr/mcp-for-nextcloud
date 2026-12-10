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
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckEconomicDocuments;
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\EconomicDocumentSchema;
use OCA\Mcp\Mcp\Tools\Tool;

final class ListEconomicDocuments implements Tool {
    public function __construct(private BudgetCheckEconomicDocuments $documents) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_list_economic_documents',
            'List visible received or issued economic documents and their native references in a BudgetCheck workspace.',
            ['workspaceId' => EconomicDocumentSchema::ID] + EconomicDocumentSchema::PAGE,
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->documents->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
