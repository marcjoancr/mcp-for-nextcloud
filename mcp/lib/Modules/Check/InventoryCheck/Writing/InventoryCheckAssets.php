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

/** Confirmed serialized-asset mutations delegated to the native asset service. */
final class InventoryCheckAssets {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
    ) {}

    public function snapshot(array $args, string $uid, bool $lock): array {
        $this->access->assertAssetAccess($uid);
        $service = $this->native->assets();
        $action = $this->action($args);
        if ($action === 'create') {
            $after = InventoryCheckErrors::run(fn () => $service->previewCreate($uid, [
                'name' => $args['name'] ?? null,
                'assetTag' => $args['assetTag'] ?? null,
                'description' => $args['description'] ?? null,
                'serialNumber' => $args['serialNumber'] ?? null,
                'acquiredOn' => $args['acquiredOn'] ?? null,
                'warrantyUntil' => $args['warrantyUntil'] ?? null,
                'owners' => $args['owners'] ?? null,
                'custody' => $args['custody'] ?? null,
            ]));
            return ['kind' => $action, 'target' => null, 'before' => null, 'after' => $after];
        }

        $key = $this->assetKey($args);
        $before = InventoryCheckErrors::run(fn () => $service->read($uid, $key));
        $expected = $args['expectedRevision'] ?? null;
        if (!is_int($expected) || $expected < 1) {
            throw new \InvalidArgumentException('expectedRevision must be a positive asset revision.');
        }
        if ((int)$before['revision'] !== $expected) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $target = ['id' => (int)$before['id'], 'assetKey' => $key, 'name' => (string)$before['name']];
        $after = match ($action) {
            'updateDetails' => InventoryCheckErrors::run(fn () => $service->previewDetails($uid, $key, $this->detailsPatch($args))),
            'setOwners' => InventoryCheckErrors::run(fn () => $service->previewOwners($uid, $args['owners'] ?? [])),
            'updateCustody' => InventoryCheckErrors::run(fn () => $service->previewCustody($uid, $args['custody'] ?? [])),
            'changeStatus' => InventoryCheckErrors::run(fn () => ['status' => $service->previewStatus($uid, $key, (string)($args['status'] ?? ''))]),
            default => throw new \InvalidArgumentException('Unsupported asset action.'),
        };
        return ['kind' => $action, 'target' => $target, 'before' => $before, 'after' => $after];
    }

    public function apply(array $state, string $uid): array {
        $service = $this->native->assets();
        $kind = (string)$state['kind'];
        $target = $state['target'];
        $after = $state['after'];
        $record = match ($kind) {
            'create' => InventoryCheckErrors::run(fn () => $service->create($uid, $after['details'] + [
                'owners' => $after['owners'], 'custody' => $after['custody'],
            ])),
            'updateDetails' => InventoryCheckErrors::run(fn () => $service->updateDetails($uid, $target['assetKey'], (int)$state['before']['revision'], $after)),
            'setOwners' => InventoryCheckErrors::run(fn () => $service->setOwners($uid, $target['assetKey'], (int)$state['before']['revision'], $after)),
            'updateCustody' => InventoryCheckErrors::run(fn () => $service->updateCustody($uid, $target['assetKey'], (int)$state['before']['revision'], $after)),
            'changeStatus' => InventoryCheckErrors::run(fn () => $service->changeStatus($uid, $target['assetKey'], (int)$state['before']['revision'], (string)$after['status'])),
            default => throw new \LogicException('Unreachable serialized asset action.'),
        };
        return ['record' => $record, 'id' => (int)$record['id']];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        $this->access->assertAssetAccess($uid);
        if (($args['action'] ?? null) === 'create') {
            if (isset($refs['inventorycheck_asset_id'])) {
                InventoryCheckErrors::run(fn () => $this->native->assets()->readById($uid, (int)$refs['inventorycheck_asset_id']));
            }
            return;
        }
        $key = $this->assetKey($args);
        if (isset($refs['inventorycheck_asset_id'])) {
            $record = InventoryCheckErrors::run(fn () => $this->native->assets()->readById($uid, (int)$refs['inventorycheck_asset_id']));
            if (!hash_equals($key, (string)($record['assetKey'] ?? ''))) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            return;
        }
        InventoryCheckErrors::run(fn () => $this->native->assets()->read($uid, $key));
    }

    public function references(array $written): array {
        $id = $written['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('InventoryCheck did not return a valid asset identity.');
        }
        return ['inventorycheck_asset_id' => $id];
    }

    private function action(array $args): string {
        $action = $args['action'] ?? null;
        if (!is_string($action) || !in_array($action, ['create', 'updateDetails', 'setOwners', 'updateCustody', 'changeStatus'], true)) {
            throw new \InvalidArgumentException('Choose a supported InventoryCheck asset action.');
        }
        if ($action !== 'create') {
            $this->assetKey($args);
        }
        return $action;
    }

    private function assetKey(array $args): string {
        $key = $args['assetKey'] ?? null;
        if (!is_string($key) || preg_match('/^[a-f0-9]{32}$/D', $key) !== 1) {
            throw new \InvalidArgumentException('assetKey must be a stable InventoryCheck asset key.');
        }
        return $key;
    }

    private function detailsPatch(array $args): array {
        $patch = [];
        foreach (['name', 'assetTag', 'description', 'serialNumber', 'acquiredOn', 'warrantyUntil'] as $field) {
            if (array_key_exists($field, $args)) {
                $patch[$field] = $args[$field];
            }
        }
        if ($patch === []) {
            throw new \InvalidArgumentException('Provide at least one asset detail to update.');
        }
        return $patch;
    }
}
