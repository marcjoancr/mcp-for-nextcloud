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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckProcurementLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListProcurementReceiptLinks implements Tool {
    public function __construct(private BudgetCheckProcurementLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_list_procurement_receipt_links', 'read',
            'List visible links from one BudgetCheck invoice to exact order-backed InventoryCheck stock receipts. Both app scopes are required.',
            ['workspaceId' => TreasurySchema::ID, 'documentId' => TreasurySchema::ID] + TreasurySchema::PAGE,
            ['workspaceId', 'documentId'], ['inventorycheck' => ['read']], 'inventorycheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->links->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
