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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckOnboarding;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateWorkspace implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckOnboarding $onboarding) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_create_workspace',
            'create',
            'Create a BudgetCheck household or project workspace you can manage after reviewing its confirmation plan.',
            [
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'type' => ['type' => 'string', 'enum' => ['household', 'project']],
                'currencyCode' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                'timezone' => ['type' => 'string', 'maxLength' => 64],
                'privacyMode' => ['type' => 'string', 'enum' => ['standard', 'private']],
                'primaryPlanningYear' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 2200],
                'fiscalYearStartMonth' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12],
                'projectStartDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'projectEndDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'projectTotalCapMinor' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 9999999999999],
                'billingStartDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'billingEndDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'defaultVatRateBp' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
            ],
            ['name', 'type'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->onboarding->workspaceSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->onboarding->workspaceSnapshot(...),
            $this->onboarding->createWorkspace(...),
            $this->onboarding->authorizeWorkspace(...),
            $this->onboarding->workspaceReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
