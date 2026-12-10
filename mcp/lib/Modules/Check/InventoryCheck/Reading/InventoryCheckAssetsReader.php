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

final class InventoryCheckAssetsReader {
    public function __construct(private InventoryCheckAccess $access, private InventoryCheckNativeServices $native) {}

    public function list(array $args, string $uid): array {
        $this->access->assertAssetAccess($uid);
        $limit = max(1, min(100, (int)($args['limit'] ?? 50)));
        $afterId = isset($args['afterId']) ? (int)$args['afterId'] : null;
        $status = isset($args['status']) ? (string)$args['status'] : null;
        $page = $this->native->assets()->list($uid, $limit, $afterId, $status);
        return [
            'items' => array_values(array_filter($page['items'] ?? [], 'is_array')),
            'limit' => $limit,
            'nextAfterId' => isset($page['nextAfterId']) ? (int)$page['nextAfterId'] : null,
        ];
    }

    public function read(array $args, string $uid): array {
        $this->access->assertAssetAccess($uid);
        $assetKey = (string)($args['assetKey'] ?? '');
        $asset = $this->native->assets()->read($uid, $assetKey);
        $history = $this->native->assets()->history(
            $uid,
            $assetKey,
            isset($args['beforeId']) ? (int)$args['beforeId'] : null,
            max(1, min(100, (int)($args['historyLimit'] ?? 25))),
        );
        return ['asset' => $asset, 'history' => $history];
    }
}
