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

final class AppendAnnualPlanRevision implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckAnnualPlans $plans) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('budgetcheck', 'budgetcheck_append_annual_plan_revision', 'edit',
            'Review and append a new immutable annual-plan revision. Existing revisions are preserved; unknown annual price and monthly reserves retain their native distinct meanings.',
            AnnualPlanSchema::APPEND_REVISION, ['workspaceId', 'planId', 'requestKey', 'revision']);
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->plans->revisionSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->plans->revisionSnapshot(...), $this->plans->appendRevision(...), $this->plans->authorizePlan(...),
            BudgetCheckAnnualPlans::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
