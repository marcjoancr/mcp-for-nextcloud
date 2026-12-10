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

final class DetachProcurementReceipt implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckProcurementLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_detach_procurement_receipt', 'edit',
            'Review detaching one exact stock receipt to expense allocation relation. Preserve the invoice, booked expense, stock receipt and audit history.',
            [
                'workspaceId' => TreasurySchema::ID, 'linkId' => TreasurySchema::ID,
                'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'requestKey' => ['type' => 'string', 'pattern' => '^[A-Za-z0-9][A-Za-z0-9._:-]*$', 'minLength' => 16, 'maxLength' => 64],
            ],
            ['workspaceId', 'linkId', 'reason', 'requestKey'], ['inventorycheck' => ['read']], 'inventorycheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->detachSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->links->detachSnapshot(...), $this->links->detachApply(...), $this->links->authorizeDetach(...),
            BudgetCheckProcurementLinks::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
