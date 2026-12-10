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

final class ReadEconomicDocument implements Tool {
    public function __construct(private BudgetCheckEconomicDocuments $documents) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_economic_document',
            'Read native document dates, lines, taxes, partial payments and visible expense allocation references. An original Files link is optional and requires Files read.',
            EconomicDocumentSchema::DOCUMENT + [
                'includeSourceFile' => ['type' => 'boolean'],
                'paymentsAfterId' => ['type' => 'integer', 'minimum' => 0],
                'paymentsLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            ['workspaceId', 'documentId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->documents->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
