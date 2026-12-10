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

final class ListAnnualPlans implements Tool {
    public function __construct(private BudgetCheckAnnualPlans $plans) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition('budgetcheck_list_annual_plans',
            'List a bounded page of annual expense plans for one calendar year. Amounts distinguish known annual price, monthly reserve and planning average.',
            AnnualPlanSchema::LIST, ['workspaceId', 'calendarYear']);
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->plans->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
