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
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckProcurementLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class LinkProcurementReceipt implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckProcurementLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_link_procurement_receipt', 'edit',
            'Review an exact InventoryCheck order-backed stock receipt against the selected BudgetCheck expense document line and its existing booked allocation. The relation creates no stock, expense or cash movement.',
            [
                'workspaceId' => TreasurySchema::ID, 'documentId' => TreasurySchema::ID, 'lineId' => TreasurySchema::ID,
                'allocationId' => TreasurySchema::ID, 'orderSheetId' => TreasurySchema::ID, 'movementId' => TreasurySchema::ID,
                'requestKey' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]*$', 'minLength' => 16, 'maxLength' => 64],
            ],
            ['workspaceId', 'documentId', 'lineId', 'allocationId', 'orderSheetId', 'movementId', 'requestKey'], ['inventorycheck' => ['read']], 'inventorycheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->linkSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->links->linkSnapshot(...), $this->links->linkApply(...), $this->links->authorizeLink(...),
            BudgetCheckProcurementLinks::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
