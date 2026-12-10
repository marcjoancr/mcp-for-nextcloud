<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;

/** Exact location-scoped keyset read; never aggregates or names other locations. */
final class InventoryCheckTrackedStockPageReader {
    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
    ) {}

    public function read(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        if ($this->native->trackedStockPageStatus() !== 'available') {
            throw new ToolFailure('InventoryCheck requires a native tracked-stock paging extension.');
        }
        $itemId = (int)($arguments['itemId'] ?? 0);
        $locationId = (int)($arguments['locationId'] ?? 0);
        if ($itemId < 1 || $locationId < 1) {
            throw new \InvalidArgumentException('Choose one valid InventoryCheck item and one location.');
        }
        $limit = max(1, min(100, (int)($arguments['limit'] ?? 50)));
        $afterCode = $arguments['afterCode'] ?? null;
        if ($afterCode !== null && (!is_string($afterCode) || $afterCode === '' || strlen($afterCode) > 64)) {
            throw new \InvalidArgumentException('Use the nextAfterCode returned by the prior page.');
        }
        $page = InventoryCheckErrors::run(fn () => $this->native->lots()->lotsWithStockAtLocationPage(
            $uid,
            $itemId,
            $locationId,
            $limit,
            $afterCode,
        ));
        foreach ($page['items'] as &$item) {
            $item['quantity'] = $this->rules->toDisplay($item['qty']);
            unset($item['qty']);
        }
        unset($item);
        return $page;
    }
}
