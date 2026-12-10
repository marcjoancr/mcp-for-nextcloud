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
use OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks\ProjectWorkspaceLinkSchema;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadProjectWorkspaceLink implements Tool {
    public function __construct(private BudgetCheckProjectWorkspaceLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_read_project_workspace_link', 'read',
            'Read the persistent BudgetCheck workspace relationship for one exact ProjectCheck project. The native service hides the relationship unless both current endpoint permissions allow it.',
            ['projectId' => ProjectWorkspaceLinkSchema::id('Exact ProjectCheck project ID.')],
            ['projectId'], ['projectcheck' => ['read']], 'projectcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->links->readByProject($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
