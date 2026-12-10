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
use OCA\Mcp\Modules\Check\BudgetCheck\AnnualPlans\AnnualPlanSchema;
use OCA\Mcp\Modules\Check\BudgetCheck\AnnualPlans\BudgetCheckAnnualPlans;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateAnnualPlan implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckAnnualPlans $plans) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('budgetcheck', 'budgetcheck_create_annual_plan', 'create',
            'Review and create one annual expense plan with 12 monthly amounts and reserves. Null means unknown; zero means known zero. Annual price and reserves are separate, and the native service validates their totals.',
            AnnualPlanSchema::CREATE, ['workspaceId', 'requestKey', 'title', 'calendarYear', 'categoryId', 'payerId', 'revision']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->plans->createSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->plans->createSnapshot(...), $this->plans->create(...), $this->plans->authorizePlan(...),
            BudgetCheckAnnualPlans::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
