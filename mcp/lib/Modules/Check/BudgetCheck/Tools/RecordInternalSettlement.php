<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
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

final class RecordInternalSettlement implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InternalDebtOperations $debts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_record_internal_settlement', 'edit',
            'Record a partial or full payment that already took place. This does not initiate a payment or post a BudgetCheck transaction.',
            InternalDebtSchema::TARGET + ['amountMinor' => InternalDebtSchema::AMOUNT, 'paidOn' => InternalDebtSchema::DATE,
                'settlementType' => InternalDebtSchema::SETTLEMENT_TYPE, 'concept' => InternalDebtSchema::CONCEPT],
            ['workspaceId', 'debtId', 'amountMinor', 'paidOn'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->debts->settlementSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->debts->settlementSnapshot(...),
            $this->debts->settle(...), $this->debts->authorize(...), InternalDebtOperations::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
