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
use OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks\ProjectWorkspaceLinkSchema;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class LinkProjectWorkspace implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckProjectWorkspaceLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_link_project_workspace', 'edit',
            'Create the persistent relationship between one ProjectCheck project and one BudgetCheck project workspace after reviewing its exact IDs and current state. Requires native edit access in ProjectCheck and manager access in BudgetCheck.',
            [
                'projectId' => ProjectWorkspaceLinkSchema::id('Exact ProjectCheck project ID.'),
                'workspaceId' => ProjectWorkspaceLinkSchema::id('Exact BudgetCheck project workspace ID.'),
                'requestKey' => ProjectWorkspaceLinkSchema::requestKey(),
            ],
            ['projectId', 'workspaceId', 'requestKey'], ['projectcheck' => ['edit']], 'projectcheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->linkSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->links->linkSnapshot(...), $this->links->link(...),
            $this->links->authorizeLink(...), BudgetCheckProjectWorkspaceLinks::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
