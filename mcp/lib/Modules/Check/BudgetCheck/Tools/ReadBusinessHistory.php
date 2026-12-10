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
use OCA\Mcp\Modules\Check\BudgetCheck\Reports\BusinessHistory;

final class ReadBusinessHistory implements Tool {
    public function __construct(private BusinessHistory $history) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_business_history',
            'Read native settlement and reversal history for one internal debt or payment and void history for one economic document. Events retain the actor, recording time, effective date and correction reason where recorded.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'kind' => ['type' => 'string', 'enum' => ['internal_debt', 'economic_document']],
                'objectId' => ['type' => 'integer', 'minimum' => 1],
                'afterId' => ['type' => 'integer', 'minimum' => 0],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25],
            ],
            ['workspaceId', 'kind', 'objectId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->history->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
