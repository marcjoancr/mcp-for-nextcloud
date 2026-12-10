<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Reading;

use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;

final class InventoryCheckOrderSheets {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
    ) {}

    public function list(array $args, string $uid): array {
        $this->access->assertOfficeAccess($uid);
        $limit = $args['limit'] ?? 50;
        $offset = $args['offset'] ?? 0;
        $rows = $this->native->orderSheets()->list($uid, $args['status'] ?? null, $limit + 1, $offset)['data'];
        $hasMore = count($rows) > $limit;
        $next = $offset + $limit;
        return ['items' => array_slice($rows, 0, $limit), 'sort' => 'id_desc', 'hasMore' => $hasMore,
            'nextOffset' => $hasMore && $next <= 10000 ? $next : null, 'currencyCode' => null];
    }

    public function read(array $args, string $uid): array {
        $this->access->assertOfficeAccess($uid);
        $order = $this->native->orderSheets()->show($uid, $args['orderSheetId']);
        foreach ($order['lines'] as &$line) {
            $line['qty'] = $this->rules->toDisplay($line['qty']);
            $line['receivedQty'] = $this->rules->toDisplay($line['receivedQty']);
        }
        unset($line);
        return $order + ['currencyCode' => null];
    }
}
