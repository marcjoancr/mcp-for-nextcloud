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
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtOperations;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReverseInternalSettlement implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InternalDebtOperations $debts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_reverse_internal_settlement', 'edit',
            'Reverse an incorrectly recorded internal debt settlement while retaining its original record and audit history.',
            InternalDebtSchema::TARGET + [
                'settlementId' => InternalDebtSchema::SETTLEMENT_ID,
                'reason' => InternalDebtSchema::TEXT,
            ],
            ['workspaceId', 'debtId', 'settlementId', 'reason'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->debts->reversalSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->debts->reversalSnapshot(...),
            $this->debts->reverse(...), $this->debts->authorize(...), InternalDebtOperations::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
