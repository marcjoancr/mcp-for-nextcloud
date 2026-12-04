<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Reading;

use OCA\Mcp\Modules\Check\HomeCheck\Access\HomeCheckAccess;
use OCA\Mcp\Modules\Check\HomeCheck\Integration\HomeCheckNativeServices;

final class HomeCheckStoredLayout {
    public function __construct(private HomeCheckAccess $access, private HomeCheckNativeServices $native) {}

    /** Read a personal layout without invoking the native first-visit write. */
    public function snapshot(string $uid): ?array {
        $this->access->assertReadAccess($uid);
        $raw = $this->native->writeGuard()->readRaw($uid);
        if ($raw === null) {
            return null;
        }
        $stored = $this->native->validator()->validate(json_decode($raw, true, 512, JSON_THROW_ON_ERROR), true);
        $live = $this->native->layout()->liveEntries();
        $merged = $this->native->merger()->merge($stored, $live);
        unset($merged['changed']);
        return ['layout' => $merged, 'tiles' => self::tiles($merged, $live)];
    }

    private static function tiles(array $layout, array $live): array {
        $names = array_column($live, 'name', 'id');
        return array_map(static fn (array $item): array => [
            'id' => $item['id'],
            'type' => $item['type'],
            'name' => $item['name'] ?? $names[$item['id']] ?? $item['id'],
        ], $layout['items']);
    }

    public function listOwn(string $uid): array {
        $snapshot = $this->snapshot($uid);
        return [
            'hasPersonalLayout' => $snapshot !== null,
            'revision' => $snapshot['layout']['revision'] ?? null,
            'items' => $snapshot['tiles'] ?? [],
        ];
    }
}
