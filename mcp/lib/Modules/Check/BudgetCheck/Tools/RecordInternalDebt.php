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

final class RecordInternalDebt implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InternalDebtOperations $debts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_record_internal_debt', 'create',
            'Record an internal debt between two workspace members. The record is tracked separately from BudgetCheck transactions.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'title' => InternalDebtSchema::TEXT,
                'debtorId' => InternalDebtSchema::MEMBER,
                'creditorId' => InternalDebtSchema::MEMBER,
                'amountMinor' => InternalDebtSchema::AMOUNT,
                'incurredOn' => InternalDebtSchema::DATE,
            ],
            ['workspaceId', 'title', 'debtorId', 'creditorId', 'amountMinor', 'incurredOn'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->debts->createSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->debts->createSnapshot(...),
            $this->debts->create(...), $this->debts->authorize(...), InternalDebtOperations::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
