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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckWorkspaceSettings;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class UpdateWorkspace implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckWorkspaceSettings $settings) {}

    public static function definition(): ToolDefinition {
        $date = ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'];
        $optionalDate = array_replace($date, ['type' => ['string', 'null']]);
        $minor = ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 9_999_999_999_999];
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_update_workspace', 'edit',
            'Update native settings for a workspace you manage. Household and project workspaces accept different fields.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                'currencyCode' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                'timezone' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 64],
                'privacyMode' => ['type' => 'string', 'enum' => ['standard', 'private']],
                'overspendThresholdMinor' => $minor,
                'primaryPlanningYear' => ['type' => ['integer', 'null'], 'minimum' => 1900, 'maximum' => 2200],
                'autoCopyBudgetsFromPreviousMonth' => ['type' => 'boolean'],
                'includeSpecialsInTotalsDefault' => ['type' => 'boolean'],
                'generatePlannedFromBudgetsDefault' => ['type' => 'boolean'],
                'defaultSavingsTargetMode' => ['type' => ['string', 'null'], 'enum' => ['percentage', 'absolute', 'hybrid', null]],
                'defaultSavingsTargetPercentBp' => ['type' => ['integer', 'null'], 'minimum' => 0, 'maximum' => 10000],
                'defaultSavingsTargetMinor' => $minor,
                'projectStartDate' => $date,
                'projectEndDate' => $date,
                'billingStartDate' => $optionalDate,
                'billingEndDate' => $optionalDate,
                'projectTotalCapMinor' => $minor,
            ],
            ['workspaceId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->settings->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->settings->snapshot(...),
            $this->settings->apply(...), $this->settings->authorize(...), $this->settings->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
