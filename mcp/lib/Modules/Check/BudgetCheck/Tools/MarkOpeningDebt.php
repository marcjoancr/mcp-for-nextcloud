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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckExpenseSplits;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class MarkOpeningDebt implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckExpenseSplits $splits) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_mark_opening_debt', 'edit', 'Review and designate one existing debt as the opening balance without changing its original amount or settlements.',
            InternalDebtSchema::TARGET + [
                'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
            ],
            ['workspaceId', 'debtId', 'reason'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->splits->openingSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->splits->openingSnapshot(...), $this->splits->markOpening(...),
            $this->splits->authorizeOpening(...), BudgetCheckExpenseSplits::openingReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
