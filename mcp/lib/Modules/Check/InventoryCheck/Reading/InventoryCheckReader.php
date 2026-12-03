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
