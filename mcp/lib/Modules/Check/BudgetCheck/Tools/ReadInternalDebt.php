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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtOperations;

final class ReadInternalDebt implements Tool {
    public function __construct(private InternalDebtOperations $debts) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_internal_debt',
            'Read an internal debt and its settlements as a workspace manager or a participant with workspace access.',
            InternalDebtSchema::TARGET + InternalDebtSchema::PAGE,
            ['workspaceId', 'debtId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->debts->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
