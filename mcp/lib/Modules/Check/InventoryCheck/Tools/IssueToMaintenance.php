<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);
namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckLinkedIssues;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class IssueToMaintenance implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private InventoryCheckLinkedIssues $issues, private InventoryCheckNativeServices $native) {}
    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('inventorycheck', 'inventorycheck_issue_to_maintenance', 'edit', 'After confirmation, issue stock and attach the native movement reference to an authorized MaintenanceCheck work order.', [
            'itemId' => InventoryCheckToolDefinition::id(Translator::t('InventoryCheck item ID.')),
            'locationId' => InventoryCheckToolDefinition::id(Translator::t('Visible source InventoryCheck location ID.')),
            'destinationId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Existing authorized MaintenanceCheck work order ID.'],
            'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0, 'maximum' => 1000000],
            'reason' => ['type' => 'string', 'maxLength' => 512],
        ], ['itemId', 'locationId', 'destinationId', 'quantity'], ['maintenancecheck' => ['read']], 'maintenancecheck');
    }
    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, fn (array $a, string $u, bool $l): array => $this->issues->snapshot($a, $u, $l, 'maintenance'));
    }
    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            fn (array $a, string $u, bool $l): array => $this->issues->snapshot($a, $u, $l, 'maintenance'),
            $this->issues->apply(...),
            function (array $a, string $u, array $r): void { $this->issues->authorize($a, $u, $r, 'maintenance'); },
            fn (array $r): array => $this->issues->references($r, 'maintenance'));
        if (($result['operation']['state'] ?? null) === 'succeeded' && empty($result['operation']['replayed'])) {
            $id = $result['itemId'] ?? ($result['operation']['resource_refs']['item_id'] ?? null);
            if (is_int($id) && $id > 0) { try { $this->native->movements()->notifyLowStockAfterChange($id); } catch (\Throwable) {} }
        }
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
