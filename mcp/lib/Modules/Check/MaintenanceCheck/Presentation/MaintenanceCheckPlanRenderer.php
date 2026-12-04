<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class MaintenanceCheckPlanRenderer {
    public static function checklist(array $plan): ?string {
        $before = $plan['before'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($before['workOrderId'], $before['itemCode'], $before['label'], $after['result'])) { return null; }
        $lines = [
            'Record checklist result for ' . PlanText::quoted((string)$before['label'])
                . ' (' . PlanText::quoted((string)$before['itemCode']) . ') on work order #' . PlanText::inline((string)$before['number']),
            'Current result · ' . PlanText::inline((string)($before['result'] ?? 'not recorded')),
            'New result · ' . PlanText::inline((string)$after['result']),
        ];
        if (($after['note'] ?? null) !== null && $after['note'] !== '') { $lines[] = 'Note · ' . PlanText::quoted((string)$after['note']); }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function draft(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['title'], $after['customerName'], $after['customerId'])) {
            return null;
        }
        $lines = [
            'Corrective work order draft ' . PlanText::quoted($after['title']),
            'Customer · ' . PlanText::quoted($after['customerName']) . ' (#' . $after['customerId'] . ')',
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function photoAttachment(array $plan): ?string {
        $before = $plan['before'] ?? [];
        $workOrder = $before['workOrder'] ?? [];
        $file = $before['file'] ?? [];
        if (!isset($workOrder['number'], $file['name'], $file['mime'], $file['sizeBytes'])) { return null; }
        $lines = [
            'Attach image ' . PlanText::quoted((string)$file['name']) . ' to work order ' . PlanText::quoted((string)$workOrder['number']),
            'File · ' . PlanText::inline((string)$file['mime']) . ' · ' . PlanText::inline((string)$file['sizeBytes']) . ' bytes',
            'Work order status · ' . PlanText::inline((string)$workOrder['status']),
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) { $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.'; }
        return implode("\n\n", $lines);
    }
}
