<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;

/** Uses InventoryCheck's atomic two-location transfer service; no balances are written here. */
final class InventoryCheckTransfers {
    private ?int $pendingScale = null;

    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->pendingScale = null;
        $source = (int)$arguments['fromLocationId'];
        $destination = (int)$arguments['toLocationId'];
        if ($source === $destination) {
            throw new \InvalidArgumentException('Choose two different InventoryCheck locations.');
        }
        // Native transfer enforces ACL for both locations again during apply.
        $item = $this->access->adjustmentTarget($uid, (int)$arguments['itemId'], $source)['item'];
        $this->access->adjustmentTarget($uid, (int)$arguments['itemId'], $destination);
        $scale = $this->rules->currentScale();
        $qty = $this->rules->toStorage($arguments['quantity']);
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Transfer quantity must be greater than zero.');
        }
        if ($this->rules->currentScale() !== $scale) {
            throw new \InvalidArgumentException('InventoryCheck quantity units changed. Review the transfer again.');
        }
        $trackMode = (string)($item['trackMode'] ?? 'none');
        $this->native->requireTrackedSource($trackMode);
        $lotCode = $this->rules->normalizeLotCode($arguments['lotCode'] ?? null, $trackMode);
        $reason = $this->rules->normalizeReason($arguments['reason'] ?? null);
        $from = $this->native->locations()->get($uid, $source);
        $to = $this->native->locations()->get($uid, $destination);
        return ['transfer' => [
            'itemId' => (int)$item['id'], 'itemName' => (string)($item['name'] ?? ''),
            'fromLocationId' => $source, 'fromLocationName' => (string)($from['name'] ?? ''),
            'toLocationId' => $destination, 'toLocationName' => (string)($to['name'] ?? ''),
            'quantityStorage' => $qty, 'quantity' => $this->rules->toDisplay($qty),
            'quantityScale' => $scale, 'reason' => $reason, 'lotCode' => $lotCode, 'trackMode' => $trackMode,
        ]];
    }

    public function apply(array $state, string $uid): array {
        $transfer = $state['transfer'];
        if ($this->rules->currentScale() !== $transfer['quantityScale']) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed. Review the transfer again.');
        }
        $result = $this->native->movements()->transfer(
            $uid,
            $transfer['itemId'],
            $transfer['fromLocationId'],
            $transfer['toLocationId'],
            $transfer['quantityStorage'],
            $transfer['reason'],
            $transfer['lotCode'],
        );
        $movements = $result['movements'] ?? [];
        return [
            'itemId' => $transfer['itemId'],
            'fromLocationId' => $transfer['fromLocationId'],
            'toLocationId' => $transfer['toLocationId'],
            'outMovementId' => $movements[0]['id'] ?? null,
            'inMovementId' => $movements[1]['id'] ?? null,
            'quantityScale' => $transfer['quantityScale'],
        ];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $item = (int)($privateRefs['inventorycheck_item_id'] ?? $arguments['itemId']);
        $from = (int)($privateRefs['inventorycheck_from_location_id'] ?? $arguments['fromLocationId']);
        $to = (int)($privateRefs['inventorycheck_to_location_id'] ?? $arguments['toLocationId']);
        if ($item !== (int)$arguments['itemId'] || $from !== (int)$arguments['fromLocationId'] || $to !== (int)$arguments['toLocationId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->adjustmentTarget($uid, $item, $from);
        $this->access->adjustmentTarget($uid, $item, $to);
        if ($this->pendingScale !== null) {
            $scale = $this->pendingScale;
            $this->pendingScale = null;
            if ($this->rules->currentScale() !== $scale) {
                throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed before commit.');
            }
        }
    }

    public function references(array $result): array {
        $refs = [];
        foreach ([
            'itemId' => 'inventorycheck_item_id',
            'fromLocationId' => 'inventorycheck_from_location_id',
            'toLocationId' => 'inventorycheck_to_location_id',
            'outMovementId' => 'inventorycheck_out_movement_id',
            'inMovementId' => 'inventorycheck_in_movement_id',
        ] as $field => $key) {
            if (is_int($result[$field] ?? null) && $result[$field] > 0) { $refs[$key] = $result[$field]; }
        }
        if (count($refs) !== 5 || !is_int($result['quantityScale'] ?? null)) {
            throw new \LogicException('InventoryCheck did not return valid transfer references.');
        }
        $this->pendingScale = $result['quantityScale'];
        return $refs;
    }
}
