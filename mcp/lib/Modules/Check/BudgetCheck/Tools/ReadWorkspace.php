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
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Presentation\WorkspaceRecord;

final class ReadWorkspace implements Tool {
    public function __construct(private BudgetCheckAccess $access, private WorkspaceRecord $record) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_workspace',
            'Read native configuration and allowed actions for a BudgetCheck workspace you can access.',
            ['workspaceId' => BudgetCheckQuery::workspaceId()],
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $workspace = $this->access->workspace($arguments['workspaceId'], $context->userId);
        $result = ['workspace' => $this->record->build($workspace)];
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
