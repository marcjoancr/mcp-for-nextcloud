<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** Confirmed, office-only writes to InventoryCheck's item and location catalogues. */
final class InventoryCheckMasterData {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock, string $kind, bool $create): array {
        $this->access->assertOfficeAccess($uid);
        $idField = $kind === 'item' ? 'itemId' : 'locationId';
        $service = $this->nativeService($kind);
        $before = null;
        $target = [];

        if (!$create) {
            $id = (int)$arguments[$idField];
            $record = InventoryCheckErrors::run(fn () => $service->get($uid, $id));
            if ($kind === 'item') {
                $record = $this->rules->formatItem($record);
            }
            $before = self::publicRecord($record, $kind);
            if ($kind === 'location' && array_key_exists('notes', $arguments)) {
                $before['notes'] = $record['notes'] ?? null;
            }
            $codeField = $kind === 'item' ? 'sku' : 'code';
            $target = [
                'id' => $id,
                'name' => (string)($before['name'] ?? ''),
                'code' => (string)($before[$codeField] ?? ''),
            ];
        }

        $after = $create ? self::defaultCreateFields($kind) : [];
        foreach (self::writableFields($kind) as $field) {
            if (array_key_exists($field, $arguments)) {
                $after[$field] = $arguments[$field];
            }
        }

        if (!$create && $after === []) {
            throw new \InvalidArgumentException('Provide at least one InventoryCheck field to update.');
        }

        if ($kind === 'item' && !array_key_exists('scanCode', $after) && $create && isset($after['sku'])) {
            $after['scanCode'] = $after['sku'];
        }

        if ($kind === 'item') {
            $this->validateItemPlan($after, $before);
        }

        return ['target' => $target, 'before' => $before, 'after' => $after];
    }

    public function apply(array $state, string $uid, string $kind, bool $create): array {
        $service = $this->nativeService($kind);
        if ($create) {
            $input = $kind === 'item' ? $this->itemStorageInput($state['after']) : $state['after'];
            $record = InventoryCheckErrors::run(fn () => $service->create($uid, $input));
        } else {
            $input = $kind === 'item' ? $this->itemStorageInput($state['after']) : $state['after'];
            $record = InventoryCheckErrors::run(fn () => $service->update(
                $uid,
                (int)$state['target']['id'],
                $input,
            ));
        }

        $id = (int)($record['id'] ?? 0);
        if ($id < 1) {
            throw new \LogicException('InventoryCheck did not return a valid master-data identity.');
        }
        if ($kind === 'item') {
            $record = $this->rules->formatItem($record);
        }
        return ['record' => self::publicRecord($record, $kind, $state['after']), 'id' => $id];
    }

    public function authorize(array $arguments, string $uid, array $refs, string $kind, bool $create): void {
        $this->access->assertOfficeAccess($uid);
        if (!$create) {
            $idField = $kind === 'item' ? 'itemId' : 'locationId';
            $id = $refs['inventorycheck_' . $kind . '_id'] ?? (int)$arguments[$idField];
            if ($id !== (int)$arguments[$idField]) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $service = $this->nativeService($kind);
            InventoryCheckErrors::run(fn () => $service->get($uid, $id));
        }
    }

    public function references(array $result, string $kind): array {
        $id = $result['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('InventoryCheck did not return a valid master-data identity.');
        }
        return ['inventorycheck_' . $kind . '_id' => $id];
    }

    private static function publicRecord(array $record, string $kind, ?array $changed = null): array {
        if ($kind === 'location') {
            return array_intersect_key($record, array_flip(['id', 'code', 'name', 'kind', 'parentId', 'active']));
        }
        $master = array_intersect_key($record, array_flip(['id', 'sku', 'scanCode', 'name', 'description', 'uom', 'trackMode', 'active']));
        $details = array_intersect_key($record, array_flip([
            'reorderLevel', 'targetStock', 'orderPackQty', 'orderPackPriceMinor', 'lastPriceMinor',
            'supplierName', 'supplierSku', 'supplierNote', 'supplierLeadDays', 'category', 'criticality',
        ]));
        return $changed === null || array_intersect_key($details, $changed) !== [] ? $master + $details : $master;
    }

    /** Convert the three QtyScale dimensions from display to native storage units. */
    private function itemStorageInput(array $input): array {
        foreach (['reorderLevel', 'targetStock', 'orderPackQty'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] !== null && $input[$field] !== '') {
                $input[$field] = $this->rules->toStorage($input[$field]);
            }
        }
        if (isset($input['orderPackQty']) && $input['orderPackQty'] < 1) {
            throw new \InvalidArgumentException('Package quantity must be greater than zero.');
        }
        foreach ([
            'targetStock', 'orderPackQty', 'orderPackPriceMinor', 'lastPriceMinor',
            'supplierName', 'supplierSku', 'supplierNote', 'supplierLeadDays',
        ] as $field) {
            if (array_key_exists($field, $input) && $input[$field] === null) {
                // In the native camelCase-or-snake_case input, an empty value clears this field.
                $input[$field] = '';
            }
        }
        return $input;
    }

    /** Reject target/reorder combinations that the native service would reject after confirmation. */
    private function validateItemPlan(array $after, ?array $before): void {
        $planned = array_replace($before ?? [], $after);
        $reorder = $planned['reorderLevel'] ?? 0;
        $target = $planned['targetStock'] ?? null;
        if ($target !== null && $target !== '') {
            $reorderStorage = $this->rules->toStorage($reorder);
            $targetStorage = $this->rules->toStorage($target);
            if ($targetStorage < $reorderStorage) {
                throw new \InvalidArgumentException('Target stock cannot be below the reorder level.');
            }
        }
        // Validate every provided quantity now while keeping its display form in the plan.
        $this->itemStorageInput($after);
    }

    private function nativeService(string $kind): object {
        return $kind === 'item' ? $this->native->items() : $this->native->locations();
    }

    /** @return list<string> */
    private static function writableFields(string $kind): array {
        if ($kind === 'item') {
            return [
                'sku', 'scanCode', 'name', 'description', 'uom', 'trackMode',
                'reorderLevel', 'targetStock', 'orderPackQty', 'orderPackPriceMinor', 'lastPriceMinor',
                'supplierName', 'supplierSku', 'supplierNote', 'supplierLeadDays', 'category', 'criticality',
            ];
        }
        return ['code', 'name', 'kind', 'notes', 'parentId'];
    }

    /** @return array<string, mixed> */
    private static function defaultCreateFields(string $kind): array {
        if ($kind === 'item') {
            return ['uom' => 'pcs', 'trackMode' => 'none'];
        }
        return ['kind' => 'other'];
    }
}
