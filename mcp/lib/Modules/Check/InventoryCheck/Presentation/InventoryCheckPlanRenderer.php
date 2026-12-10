<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class InventoryCheckPlanRenderer {
    public static function masterData(array $plan): ?string {
        $action = (string)($plan['action'] ?? '');
        $isItem = str_contains($action, '_item');
        $subject = $isItem ? 'item' : 'location';
        $verb = str_contains($action, '_create_') ? 'Create' : 'Update';
        $target = $plan['target'] ?? [];
        $fields = $plan['after'] ?? [];
        if (!is_array($target) || !is_array($fields) || $fields === []) { return null; }
        $lines = [$verb . ' InventoryCheck ' . $subject . ($verb === 'Create' ? '' : ' ' . PlanText::quoted((string)($target['name'] ?? $target['code'] ?? '')))];
        foreach ([
            'code', 'sku', 'name', 'kind', 'uom', 'trackMode', 'description', 'scanCode', 'parentId', 'notes',
            'reorderLevel', 'targetStock', 'orderPackQty', 'orderPackPriceMinor', 'lastPriceMinor',
            'supplierName', 'supplierSku', 'supplierNote', 'supplierLeadDays', 'category', 'criticality',
        ] as $field) {
            if (array_key_exists($field, $fields)) {
                $value = $fields[$field];
                $lines[] = $field . ' · ' . PlanText::quoted($value === null ? 'none' : (string)$value);
            }
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function linkedIssue(array $plan): ?string {
        $issue = $plan['issue'] ?? [];
        if (!isset($issue['destinationKind'], $issue['destinationId'], $issue['destinationLabel'], $issue['itemName'], $issue['locationName'], $issue['quantity'])) { return null; }
        $destinationName = $issue['destinationKind'] === 'project' ? 'ProjectCheck project' : 'MaintenanceCheck work order';
        $lines = [
            'Issue item ' . PlanText::quoted((string)$issue['itemName'])
                . ' at ' . PlanText::quoted((string)$issue['locationName'])
                . ' and reference ' . $destinationName . ' ' . PlanText::quoted((string)$issue['destinationLabel'])
                . ' (#' . PlanText::inline((string)$issue['destinationId']) . ')',
            'Quantity · ' . PlanText::inline((string)$issue['quantity']),
        ];
        if (($issue['reason'] ?? null) !== null) { $lines[] = 'Reason · ' . PlanText::quoted((string)$issue['reason']); }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function movement(array $plan): ?string {
        $movement = $plan['movement'] ?? [];
        if (!isset($movement['direction'], $movement['itemName'], $movement['locationName'], $movement['quantity'])) { return null; }
        $verb = $movement['direction'] === 'receive' ? 'Receive stock' : 'Issue stock';
        $lines = [
            $verb . ' for item ' . PlanText::quoted((string)$movement['itemName'])
                . ' at location ' . PlanText::quoted((string)$movement['locationName']),
            'Quantity · ' . PlanText::inline((string)$movement['quantity']),
        ];
        if (isset($movement['orderSheetId'])) {
            $lines[] = 'Order sheet #' . (int)$movement['orderSheetId'];
        }
        if (($movement['reason'] ?? null) !== null) { $lines[] = 'Reason · ' . PlanText::quoted((string)$movement['reason']); }
        if (($movement['lotCode'] ?? null) !== null) {
            $lines[] = 'Tracking · ' . PlanText::inline((string)($movement['trackMode'] ?? '')) . ' · ' . PlanText::quoted((string)$movement['lotCode']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function transfer(array $plan): ?string {
        if (!isset($plan['transfer']['itemName'], $plan['transfer']['fromLocationName'], $plan['transfer']['toLocationName'], $plan['transfer']['quantity'])) {
            return null;
        }
        $transfer = $plan['transfer'];
        $lines = [
            'Transfer item ' . PlanText::quoted((string)$transfer['itemName'])
                . ' from ' . PlanText::quoted((string)$transfer['fromLocationName'])
                . ' to ' . PlanText::quoted((string)$transfer['toLocationName']),
            'Quantity · ' . PlanText::inline((string)$transfer['quantity']),
        ];
        if (($transfer['reason'] ?? null) !== null) { $lines[] = 'Reason · ' . PlanText::quoted((string)$transfer['reason']); }
        if (($transfer['lotCode'] ?? null) !== null) {
            $lines[] = 'Tracking · ' . PlanText::inline((string)($transfer['trackMode'] ?? '')) . ' · ' . PlanText::quoted((string)$transfer['lotCode']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function adjustment(array $plan): ?string {
        if (!isset($plan['target']['itemName'], $plan['target']['locationName'], $plan['change']['delta'])) {
            return null;
        }
        $target = $plan['target'];
        $change = $plan['change'];
        $delta = (string)$change['delta'];
        $lines = [
            'Adjust stock for item ' . PlanText::quoted((string)$target['itemName'])
                . ' at location ' . PlanText::quoted((string)$target['locationName']),
            'Relative quantity change · ' . PlanText::inline($delta),
        ];
        if (isset($change['reason']) && $change['reason'] !== null) {
            $lines[] = 'Reason · ' . PlanText::quoted((string)$change['reason']);
        }
        if (isset($change['reasonCode']) && $change['reasonCode'] !== null) {
            $lines[] = 'Reason code · ' . PlanText::inline((string)$change['reasonCode']);
        }
        if (isset($change['lotCode']) && $change['lotCode'] !== null) {
            $lines[] = 'Lot or serial · ' . PlanText::quoted((string)$change['lotCode']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
