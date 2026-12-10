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

final class DetachProjectWorkspace implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckProjectWorkspaceLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_detach_project_workspace', 'edit',
            'Detach one existing ProjectCheck and BudgetCheck relationship after reviewing its exact current IDs and revision. The native audit history remains. Provide a reason; the original ProjectCheck project and BudgetCheck workspace are retained.',
            [
                'linkId' => ProjectWorkspaceLinkSchema::id('Exact native relationship ID.'),
                'requestKey' => ProjectWorkspaceLinkSchema::requestKey(),
                'reason' => ProjectWorkspaceLinkSchema::reason(),
            ],
            ['linkId', 'requestKey', 'reason'], ['projectcheck' => ['edit']], 'projectcheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->detachSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->links->detachSnapshot(...), $this->links->detach(...),
            $this->links->authorizeDetach(...), BudgetCheckProjectWorkspaceLinks::references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
