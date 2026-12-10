<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\AnnualPlans\AnnualPlanSchema;
use OCA\Mcp\Modules\Check\BudgetCheck\AnnualPlans\BudgetCheckAnnualPlans;

final class ReadAnnualPlan implements Tool {
    public function __construct(private BudgetCheckAnnualPlans $plans) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition('budgetcheck_read_annual_plan',
            'Read one annual plan revision, its 12 monthly planned and reserve values, known or unknown annual price, planning average, and explicitly linked booked expenses. Booked actuals are not cash-payment evidence.',
            AnnualPlanSchema::READ, ['workspaceId', 'planId']);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->plans->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
