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

final class ListInternalDebts implements Tool {
    public function __construct(private InternalDebtOperations $debts) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_list_internal_debts',
            'List internal debts visible to you by status. Workspace managers can see all debts; members see the debts they participate in.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'status' => ['type' => 'string', 'enum' => ['open', 'settled', 'cancelled']],
            ] + InternalDebtSchema::PAGE,
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->debts->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
