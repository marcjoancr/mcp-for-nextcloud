<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Access\MaintenanceCheckAccess;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckErrors;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;

/** Confirmed checklist result changes, delegated to MaintenanceCheck's locked state machine. */
final class MaintenanceCheckChecklist {
    public function __construct(private MaintenanceCheckAccess $access, private MaintenanceCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->assertAppAccess($uid);
        $id = (int)$arguments['workOrderId'];
        $workOrder = MaintenanceCheckErrors::run(fn () => $this->native->workOrders()->get($id, $uid));
        $detail = MaintenanceCheckErrors::run(fn () => $this->native->checklist()->detail($id));
        $item = null;
        foreach ($detail['items'] ?? [] as $candidate) {
            if (($candidate['code'] ?? null) === $arguments['itemCode']) { $item = $candidate; break; }
        }
        if ($item === null) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        if (($item['visible'] ?? false) !== true) { throw new \InvalidArgumentException('This checklist item is currently hidden by a visibility rule.'); }
        return ['before' => [
            'workOrderId' => $id,
            'number' => (string)($workOrder['number'] ?? ''),
            'status' => (string)($workOrder['status'] ?? ''),
            'itemCode' => (string)$item['code'],
            'label' => (string)($item['label'] ?? ''),
            'result' => $item['result'] ?? null,
            'note' => $item['note'] ?? null,
            'visible' => (bool)($item['visible'] ?? false),
        ], 'after' => [
            'result' => $arguments['result'],
            'note' => isset($arguments['note']) ? trim((string)$arguments['note']) : null,
        ]];
    }

    public function apply(array $state, string $uid): array {
        $before = $state['before'];
        $after = $state['after'];
        $result = MaintenanceCheckErrors::run(fn () => $this->native->checklist()->setResult(
            $uid, $before['workOrderId'], $before['itemCode'], ['result' => $after['result'], 'note' => $after['note']],
        ));
        $updated = null;
        foreach ($result['items'] ?? [] as $item) {
            if (($item['code'] ?? null) === $before['itemCode']) { $updated = $item; break; }
        }
        return [
            'workOrderId' => $before['workOrderId'],
            'itemCode' => $before['itemCode'],
            'result' => $updated['result'] ?? $after['result'],
            'assessment' => $result['assessment'] ?? [],
            'clearedItemCodes' => $result['clearedItemCodes'] ?? [],
        ];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertAppAccess($uid);
        $id = $privateRefs['maintenancecheck_work_order_id'] ?? (int)$arguments['workOrderId'];
        if ($id !== (int)$arguments['workOrderId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        MaintenanceCheckErrors::run(fn () => $this->native->workOrders()->get($id, $uid));
    }

    public function references(array $result): array {
        $id = $result['workOrderId'] ?? null;
        if (!is_int($id) || $id < 1) { throw new \LogicException('MaintenanceCheck did not return a valid work order ID.'); }
        return ['maintenancecheck_work_order_id' => $id];
    }
}
