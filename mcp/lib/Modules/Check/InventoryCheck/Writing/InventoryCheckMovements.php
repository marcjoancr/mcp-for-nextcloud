<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;

/** Posts receive/issue movements through the native ledger. */
final class InventoryCheckMovements {
    private ?int $pendingScale = null;

    public function __construct(private InventoryCheckAccess $access, private InventoryCheckNativeServices $native, private InventoryCheckNativeRules $rules) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->pendingScale = null;
        $kind = (string)$arguments['direction'];
        if (!in_array($kind, ['receive', 'issue'], true)) { throw new \InvalidArgumentException('Choose receive or issue.'); }
        $target = $this->access->movementTarget($uid, (int)$arguments['itemId'], (int)$arguments['locationId'], $kind === 'receive');
        $scale = $this->rules->currentScale();
        $qty = $this->rules->toStorage($arguments['quantity']);
        if ($qty <= 0) { throw new \InvalidArgumentException('Movement quantity must be greater than zero.'); }
        if ($this->rules->currentScale() !== $scale) { throw new \InvalidArgumentException('InventoryCheck quantity units changed. Review the movement again.'); }
        $trackMode = (string)($target['item']['trackMode'] ?? 'none');
        if ($kind === 'issue') {
            $this->native->requireTrackedSource($trackMode);
        }
        $lot = $this->rules->normalizeLotCode($arguments['lotCode'] ?? null, $trackMode);
        $order = [];
        if (isset($arguments['locationCode']) && !isset($arguments['orderSheetId'])) {
            throw new \InvalidArgumentException('Use locationCode with an exact order-backed receipt.');
        }
        if (isset($arguments['orderSheetId'])) {
            if ($kind !== 'receive') {
                throw new \InvalidArgumentException('Only a receipt can reference an order sheet.');
            }
            $this->assertOrderReceiptExtension();
            $order = $this->orderSnapshot($arguments['orderSheetId'], $arguments['itemId'], $uid) + [
                'locationCode' => $arguments['locationCode'] ?? null,
            ];
        }
        return ['movement' => $order + [
            'direction' => $kind, 'itemId' => (int)$target['item']['id'], 'itemName' => (string)($target['item']['name'] ?? ''),
            'locationId' => (int)$target['location']['id'], 'locationName' => (string)($target['location']['name'] ?? ''),
            'quantityStorage' => $qty, 'quantity' => $this->rules->toDisplay($qty), 'quantityScale' => $scale,
            'reason' => $this->rules->normalizeReason($arguments['reason'] ?? null), 'lotCode' => $lot, 'trackMode' => $trackMode,
        ]];
    }

    public function apply(array $state, string $uid): array {
        $movement = $state['movement'];
        if ($this->rules->currentScale() !== $movement['quantityScale']) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed. Review the movement again.');
        }
        $native = $this->native->movements();
        if (isset($movement['orderSheetId'])) {
            $result = InventoryCheckErrors::run(fn (): array => $native->receiveAgainstOrder(
                $uid, $movement['orderSheetId'], $movement['itemId'], $movement['locationId'], $movement['quantityStorage'],
                $movement['reason'], $movement['lotCode'], null, $movement['locationCode'], false,
            ));
        } else {
            $result = $movement['direction'] === 'receive'
                ? $native->receive($uid, $movement['itemId'], $movement['locationId'], $movement['quantityStorage'], $movement['reason'], $movement['lotCode'], false)
                : $native->issue($uid, $movement['itemId'], $movement['locationId'], $movement['quantityStorage'], $movement['reason'], $movement['lotCode']);
        }
        return [
            'direction' => $movement['direction'], 'itemId' => $movement['itemId'], 'locationId' => $movement['locationId'],
            'movementId' => $result['movements'][0]['id'] ?? null, 'quantityScale' => $movement['quantityScale'],
        ] + array_intersect_key($movement, ['orderSheetId' => true]);
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $item = $privateRefs['inventorycheck_item_id'] ?? (int)$arguments['itemId'];
        $location = $privateRefs['inventorycheck_location_id'] ?? (int)$arguments['locationId'];
        if ($item !== (int)$arguments['itemId'] || $location !== (int)$arguments['locationId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $this->access->movementTarget($uid, $item, $location, $arguments['direction'] === 'receive');
        if (isset($arguments['orderSheetId'])) {
            $this->assertOrderReceiptExtension();
            $orderId = $arguments['orderSheetId'];
            if (isset($privateRefs['inventorycheck_movement_id'])) {
                if (($privateRefs['inventorycheck_order_sheet_id'] ?? null) !== $orderId) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                InventoryCheckErrors::run(fn (): array => $this->native->procurementReceipts()->readOrderBackedReceipt(
                    $uid, $orderId, $privateRefs['inventorycheck_movement_id'],
                ));
            } else {
                InventoryCheckErrors::run(fn (): array => $this->native->orderSheets()->show($uid, $orderId));
            }
        }
        if ($this->pendingScale !== null) {
            $scale = $this->pendingScale; $this->pendingScale = null;
            if ($this->rules->currentScale() !== $scale) { throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed before commit.'); }
        }
    }

    public function references(array $result): array {
        $refs = [];
        foreach (['itemId' => 'inventorycheck_item_id', 'locationId' => 'inventorycheck_location_id', 'movementId' => 'inventorycheck_movement_id'] as $field => $key) {
            if (is_int($result[$field] ?? null) && $result[$field] > 0) { $refs[$key] = $result[$field]; }
        }
        if (count($refs) !== 3 || !is_int($result['quantityScale'] ?? null)) { throw new \LogicException('InventoryCheck did not return valid movement references.'); }
        $this->pendingScale = $result['quantityScale'];
        if (isset($result['orderSheetId'])) {
            $refs['inventorycheck_order_sheet_id'] = $result['orderSheetId'];
        }
        return $refs;
    }

    private function assertOrderReceiptExtension(): void {
        try {
            $supported = method_exists($this->native->procurementReceipts(), 'readOrderBackedReceipt');
        } catch (\Throwable) {
            $supported = false;
        }
        if (!$supported) {
            throw new ToolFailure('Order-backed stock receipts require the InventoryCheck procurement companion.');
        }
    }

    private function orderSnapshot(int $orderId, int $itemId, string $uid): array {
        $order = InventoryCheckErrors::run(fn (): array => $this->native->orderSheets()->show($uid, $orderId));
        if ($order['sheet']['status'] !== 'sent') {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $lines = [];
        foreach ($order['lines'] as $line) {
            if ((int)$line['itemId'] === $itemId) {
                $lines[] = ['id' => (int)$line['id'], 'ordered' => (int)$line['qty'], 'received' => (int)$line['receivedQty']];
            }
        }
        if ($lines === []) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['orderSheetId' => $orderId, 'relatedOrderLines' => $lines];
    }
}
