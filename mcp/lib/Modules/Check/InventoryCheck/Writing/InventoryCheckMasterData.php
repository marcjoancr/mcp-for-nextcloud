<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Writing;

use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** Confirmed, office-only writes to InventoryCheck's item and location catalogues. */
final class InventoryCheckMasterData {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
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

        return ['target' => $target, 'before' => $before, 'after' => $after];
    }

    public function apply(array $state, string $uid, string $kind, bool $create): array {
        $service = $this->nativeService($kind);
        if ($create) {
            $record = InventoryCheckErrors::run(fn () => $service->create($uid, $state['after']));
        } else {
            $record = InventoryCheckErrors::run(fn () => $service->update(
                $uid,
                (int)$state['target']['id'],
                $state['after'],
            ));
        }

        $id = (int)($record['id'] ?? 0);
        if ($id < 1) {
            throw new \LogicException('InventoryCheck did not return a valid master-data identity.');
        }
        return ['record' => self::publicRecord($record, $kind), 'id' => $id];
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

    private static function publicRecord(array $record, string $kind): array {
        $fields = $kind === 'item'
            ? ['id', 'sku', 'scanCode', 'name', 'description', 'uom', 'trackMode', 'active']
            : ['id', 'code', 'name', 'kind', 'parentId', 'active'];
        return array_intersect_key($record, array_flip($fields));
    }

    private function nativeService(string $kind): object {
        return $kind === 'item' ? $this->native->items() : $this->native->locations();
    }

    /** @return list<string> */
    private static function writableFields(string $kind): array {
        if ($kind === 'item') {
            return ['sku', 'scanCode', 'name', 'description', 'uom', 'trackMode'];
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
