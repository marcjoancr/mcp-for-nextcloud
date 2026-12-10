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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListCategories implements Tool {
    public function __construct(private BudgetCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck',
            'budgetcheck_list_categories',
            'read',
            'List categories in an accessible BudgetCheck workspace, optionally including inactive categories retained for historical bookings.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'includeInactive' => ['type' => 'boolean'],
            ],
            ['workspaceId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->listCategories($arguments, $context->userId);
        return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
    }
}
