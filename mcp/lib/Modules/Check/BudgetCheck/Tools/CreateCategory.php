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

final class CreateCategory implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckOnboarding $onboarding) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_create_category',
            'create',
            'Create an income or expense category in a BudgetCheck workspace you manage after reviewing its confirmation plan.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 80],
                'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                'groupKey' => ['type' => 'string', 'maxLength' => 80],
                'isSpecial' => ['type' => 'boolean'],
            ],
            ['workspaceId', 'name', 'type'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->onboarding->categorySnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->onboarding->categorySnapshot(...),
            $this->onboarding->createCategory(...),
            $this->onboarding->authorizeCategory(...),
            $this->onboarding->categoryReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
