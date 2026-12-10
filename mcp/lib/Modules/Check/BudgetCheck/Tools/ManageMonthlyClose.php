<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\MonthlyClose\BudgetCheckMonthlyClose;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ManageMonthlyClose implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckMonthlyClose $monthlyClose) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_manage_monthly_close', 'edit',
            'Review and close or reopen one native household month. Closing records the reviewed financial snapshot and locks ledger edits for the month. Reopening retains ledger movements and frees the month for corrections. A closed ledger is separate from cash reconciliation.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'yearMonth' => ['type' => 'string', 'pattern' => '^\d{4}-(0[1-9]|1[0-2])$'],
                'action' => ['type' => 'string', 'enum' => ['close', 'reopen']],
            ],
            ['workspaceId', 'yearMonth', 'action'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->snapshot(...), $this->monthlyClose->apply(...),
            $this->monthlyClose->authorize(...), BudgetCheckMonthlyClose::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }

    private function snapshot(array $arguments, string $uid, bool $lock): array {
        $plan = $this->monthlyClose->snapshot($arguments, $uid, $lock);
        if ($plan['before']['closed'] === $plan['after']['closed']) {
            throw new BeforeEffectFailure($plan['before']['closed'] ? 'This month is already closed.' : 'This month is already open.');
        }
        return $plan;
    }
}
