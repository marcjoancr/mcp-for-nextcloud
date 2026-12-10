<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;

/** Coordinates confirmed relative stock corrections through native InventoryCheck services. */
final class InventoryCheckAdjustments {
    private ?int $pendingScale = null;

    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->pendingScale = null;
        $target = $this->access->adjustmentTarget($uid, (int)$arguments['itemId'], (int)$arguments['locationId']);
        $scale = $this->rules->currentScale();
        $delta = $this->rules->toStorage($arguments['delta']);
        if ($this->rules->currentScale() !== $scale) {
            throw new \InvalidArgumentException('InventoryCheck quantity units changed while preparing the adjustment. Review it again.');
        }
        if ($delta === 0) {
            throw new \InvalidArgumentException('Adjustment delta must not be zero.');
        }
        $reason = $this->rules->normalizeReason($arguments['reason'] ?? null);
        $reasonCode = $this->rules->normalizeReasonCode($arguments['reasonCode'] ?? null);
        $trackMode = (string)($target['item']['trackMode'] ?? 'none');
        if ($delta < 0) {
            $this->native->requireTrackedSource($trackMode);
        }
        $lotCode = $this->rules->normalizeLotCode($arguments['lotCode'] ?? null, $trackMode);
        $displayDelta = (string)$this->rules->toDisplay($delta);
        if ($delta > 0) {
            $displayDelta = '+' . $displayDelta;
        }

        return [
            'target' => [
                'itemId' => (int)$target['item']['id'],
                'itemName' => (string)($target['item']['name'] ?? ''),
                'locationId' => (int)$target['location']['id'],
                'locationName' => (string)($target['location']['name'] ?? ''),
                'trackMode' => $trackMode,
            ],
            'change' => [
                'deltaStorage' => $delta,
                'delta' => $displayDelta,
                'quantityScale' => $scale,
                'reason' => $reason,
                'reasonCode' => $reasonCode,
                'lotCode' => $lotCode,
            ],
        ];
    }

    public function apply(array $state, string $uid): array {
        $target = $state['target'];
        $change = $state['change'];
        if ($this->rules->currentScale() !== $change['quantityScale']) {
            throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed. Review the adjustment again.');
        }
        $result = InventoryCheckErrors::run(fn () => $this->native->movements()->adjust(
            $uid, $target['itemId'], $target['locationId'], 'delta', null,
            $change['deltaStorage'], $change['reason'], $change['lotCode'], false, $change['reasonCode'],
        ));
        return [
            'itemId' => $target['itemId'],
            'locationId' => $target['locationId'],
            'movementId' => $result['movements'][0]['id'] ?? null,
            'quantityScale' => $change['quantityScale'],
        ];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        if ($privateRefs === []) {
            $this->pendingScale = null;
        }
        $itemId = $privateRefs['inventorycheck_item_id'] ?? (int)$arguments['itemId'];
        $locationId = $privateRefs['inventorycheck_location_id'] ?? (int)$arguments['locationId'];
        if ($itemId !== (int)$arguments['itemId'] || $locationId !== (int)$arguments['locationId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->adjustmentTarget($uid, $itemId, $locationId);
        if ($this->pendingScale !== null) {
            $expectedScale = $this->pendingScale;
            $this->pendingScale = null;
            if ($this->rules->currentScale() !== $expectedScale) {
                throw new \OCA\Mcp\Mcp\Operations\BeforeEffectFailure('InventoryCheck quantity units changed before commit.');
            }
        }
        if (isset($privateRefs['inventorycheck_movement_id'])
            && (!is_int($privateRefs['inventorycheck_movement_id']) || $privateRefs['inventorycheck_movement_id'] < 1)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        $refs = [];
        foreach (['itemId' => 'inventorycheck_item_id', 'locationId' => 'inventorycheck_location_id', 'movementId' => 'inventorycheck_movement_id'] as $field => $key) {
            if (is_int($result[$field] ?? null) && $result[$field] > 0) {
                $refs[$key] = $result[$field];
            }
        }
        if (!isset($refs['inventorycheck_item_id'], $refs['inventorycheck_location_id'], $refs['inventorycheck_movement_id'])
            || !is_int($result['quantityScale'] ?? null)) {
            throw new \LogicException('InventoryCheck did not return valid adjustment references.');
        }
        $this->pendingScale = $result['quantityScale'];
        return $refs;
    }
}
