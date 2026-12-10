<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Reading;

use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;

final class InventoryCheckReader {
    private const MAX_LIMIT = 100;
    private const MAX_OFFSET = 10000;

    public function __construct(private InventoryCheckAccess $access, private InventoryCheckNativeServices $native, private InventoryCheckNativeRules $rules) {}

    public function listLocations(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = $this->limit($args);
        $offset = $this->offset($args);
        $result = $this->native->locations()->list(
            $uid,
            $args['active'] ?? true,
            $limit,
            $offset,
            trim((string)($args['query'] ?? '')),
        );
        return $this->page($result, $limit, $offset, [
            'id', 'code', 'name', 'kind', 'active',
        ]);
    }

    public function listItems(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = $this->limit($args);
        $offset = $this->offset($args);
        $result = $this->native->items()->list(
            $uid,
            trim((string)($args['query'] ?? '')),
            $args['active'] ?? true,
            (bool)($args['lowStock'] ?? false),
            $limit,
            $offset,
        );
        $result['data'] = array_map(fn (array $item): array => $this->rules->formatItem($item), $result['data'] ?? []);
        return $this->page($result, $limit, $offset, [
            'id', 'sku', 'name', 'description', 'uom', 'reorderLevel', 'targetStock', 'active', 'totalQty',
        ]);
    }

    /** Read one complete office-only article row, including exact restock metadata. */
    public function readItem(array $args, string $uid): array {
        $this->access->assertOfficeAccess($uid);
        $item = $this->native->items()->get($uid, (int)$args['itemId']);
        $item = $this->rules->formatItem($item);
        return array_intersect_key($item, array_fill_keys([
            'id', 'sku', 'scanCode', 'name', 'description', 'uom', 'trackMode', 'active',
            'reorderLevel', 'targetStock', 'defaultLocationId', 'hasPhoto', 'totalQty',
            'orderPackQty', 'orderPackPriceMinor', 'lastPriceMinor', 'supplierName',
            'supplierSku', 'supplierNote', 'supplierLeadDays', 'category', 'criticality',
            'onOrderQty', 'createdAt', 'updatedAt',
        ], true)) + ['currencyCode' => null];
    }

    public function listBalances(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = $this->limit($args);
        $offset = $this->offset($args);
        $result = $this->native->balances()->list(
            $uid,
            $args['itemId'] ?? null,
            $args['locationId'] ?? null,
            (bool)($args['nonZero'] ?? true),
            $limit,
            $offset,
        );
        $result['data'] = array_map(fn (array $balance): array => $this->rules->formatBalance($balance), $result['data'] ?? []);
        return $this->page($result, $limit, $offset, ['id', 'itemId', 'locationId', 'qty']);
    }

    /** List native movement rows, hiding cross-resource references in broad searches. */
    public function listMovementHistory(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = $this->limit($args);
        $offset = $this->offset($args);
        $itemId = isset($args['itemId']) ? (int)$args['itemId'] : null;
        $locationId = isset($args['locationId']) ? (int)$args['locationId'] : null;
        $from = isset($args['from']) ? (int)$args['from'] : null;
        $to = isset($args['to']) ? (int)$args['to'] : null;
        if ($from !== null && $to !== null && $from > $to) {
            throw new \InvalidArgumentException('The from timestamp must be before or equal to to.');
        }

        $projectId = isset($args['projectId']) ? (int)$args['projectId'] : null;
        $maintenanceId = isset($args['maintenanceId']) ? (int)$args['maintenanceId'] : null;
        if ($projectId !== null && $maintenanceId !== null) {
            throw new \InvalidArgumentException('Filter movement history by one Check destination at a time.');
        }
        $destinationId = $projectId ?? $maintenanceId;
        if ($destinationId !== null) {
            $rows = $this->native->movementMapper()->findByRef($projectId !== null ? 'project' : 'maint_wo', $destinationId);
            $rows = array_map(static fn ($movement): array => $movement->toApi(), $rows);
            $total = null;
        } else {
            $result = $this->native->movements()->list($uid, null, $itemId, $locationId, $from, $to, null, $limit, $offset);
            $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
            $total = max(0, (int)($result['total'] ?? count($rows)));
        }

        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)
                || ($itemId !== null && (int)($row['itemId'] ?? 0) !== $itemId)
                || ($locationId !== null && (int)($row['locationId'] ?? 0) !== $locationId)
                || ($from !== null && (int)($row['createdAt'] ?? 0) < $from)
                || ($to !== null && (int)($row['createdAt'] ?? 0) > $to)) {
                continue;
            }
            if ($destinationId !== null) {
                try {
                    // Native location ACL is authoritative for each destination-linked row.
                    $this->native->locations()->get($uid, (int)($row['locationId'] ?? 0));
                } catch (\Throwable) {
                    continue;
                }
            }
            $items[] = array_intersect_key($this->rules->formatMovement($row), array_fill_keys([
                'id', 'itemId', 'locationId', 'kind', 'qtyDelta', 'qtyAfter', 'reason', 'createdAt',
            ], true));
        }

        usort($items, static fn (array $a, array $b): int => [$b['createdAt'] ?? 0, $b['id'] ?? 0] <=> [$a['createdAt'] ?? 0, $a['id'] ?? 0]);
        if ($destinationId !== null) {
            $total = count($items);
            $items = array_slice($items, $offset, $limit);
        }
        return [
            'items' => $items,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $offset + count($items) < $total && $offset + $limit <= self::MAX_OFFSET
                ? $offset + $limit
                : null,
        ];
    }

    private function limit(array $args): int {
        return max(1, min(self::MAX_LIMIT, (int)($args['limit'] ?? 20)));
    }

    private function offset(array $args): int {
        return max(0, min(self::MAX_OFFSET, (int)($args['offset'] ?? 0)));
    }

    /** @param list<string> $fields */
    private function page(array $result, int $limit, int $offset, array $fields): array {
        $rows = is_array($result['data'] ?? null) ? $result['data'] : [];
        $total = max(0, (int)($result['total'] ?? count($rows)));
        $items = [];
        foreach (array_slice($rows, 0, $limit) as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = array_intersect_key($row, array_fill_keys($fields, true));
        }
        return [
            'items' => $items,
            'total' => $total,
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $offset + count($items) < $total && $offset + $limit <= self::MAX_OFFSET
                ? $offset + $limit
                : null,
        ];
    }
}
