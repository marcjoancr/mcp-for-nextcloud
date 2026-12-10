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
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateEconomicDocument implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckEconomicDocuments $documents) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_create_economic_document', 'create',
            'Review and record a received or issued economic document with native payee, dates, lines and an optional original file. Keep unknown dates empty.',
            EconomicDocumentSchema::CREATE,
            ['workspaceId', 'counterpartyPayeeId', 'direction', 'requestKey', 'lines'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->documents->createSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->documents->createSnapshot(...),
            $this->documents->create(...), $this->documents->authorizeCreation(...), BudgetCheckEconomicDocuments::documentReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
