<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\Reading\CustomerPendingWork;

final class ReadCustomerPendingWork implements Tool {
    public function __construct(private CustomerPendingWork $report) {}

    public static function definition(): ToolDefinition {
        $id = ['type' => 'integer', 'minimum' => 1];
        $offset = ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000];
        return CustomerCheckToolDefinition::build(
            'customercheck_read_customer_pending_work', 'read',
            'Read pending commercial work, documented amounts and separately reported expected receipts for one CustomerCheck company. Uses exact visible links to ProjectCheck customers, projects, BudgetCheck workspaces and ContractCheck records. Each source reports access and pagination independently. Use the project report to continue that project’s document or receipt page.',
            CustomerCheckToolDefinition::company() + [
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                'dealOffset' => $offset, 'activityOffset' => $offset,
                'proposalBeforeId' => $id, 'contractBeforeId' => $id,
                'projectOffset' => $offset, 'projectLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                'documentsLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                'receiptsLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
            ],
            ['workspaceId', 'companyId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->report->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
