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
use OCA\Mcp\Modules\Check\BudgetCheck\Reports\WorkspaceIntegrity;

final class ReadWorkspaceIntegrity implements Tool {
    public function __construct(private WorkspaceIntegrity $integrity) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_workspace_integrity',
            'Inspect one authorized workspace for document duplicate candidates on a bounded page, native capability or schema gaps, and optional checks of an original file and a treasury account. File changes are compared with a caller-provided ETag. Missing and inaccessible originals share one status.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'documentsAfterId' => ['type' => 'integer', 'minimum' => 0],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'documentId' => ['type' => 'integer', 'minimum' => 1],
                'expectedOriginalEtag' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'accountId' => ['type' => 'integer', 'minimum' => 1],
            ],
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        if (isset($arguments['expectedOriginalEtag']) && !isset($arguments['documentId'])) {
            throw new \InvalidArgumentException('Choose an exact economic document for the original ETag check.');
        }
        $result = $this->integrity->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
