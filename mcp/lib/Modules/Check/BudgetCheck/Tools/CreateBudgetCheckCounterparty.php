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
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateBudgetCheckCounterparty implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckCounterparties $counterparties) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_create_counterparty', 'create',
            'Review and add a native BudgetCheck counterparty. A matching normalized name returns the existing counterparty.',
            ['workspaceId' => EconomicDocumentSchema::ID, 'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180]],
            ['workspaceId', 'name'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->counterparties->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->counterparties->snapshot(...),
            $this->counterparties->create(...), $this->counterparties->authorize(...), BudgetCheckCounterparties::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
