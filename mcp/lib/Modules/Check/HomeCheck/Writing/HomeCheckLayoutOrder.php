<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\HomeCheck\Access\HomeCheckAccess;
use OCA\Mcp\Modules\Check\HomeCheck\Integration\HomeCheckNativeServices;
use OCA\Mcp\Modules\Check\HomeCheck\Reading\HomeCheckStoredLayout;

final class HomeCheckLayoutOrder {
    public function __construct(
        private HomeCheckStoredLayout $stored,
        private HomeCheckAccess $access,
        private HomeCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $current = $this->stored->snapshot($uid);
        if ($current === null) {
            throw new \InvalidArgumentException('Save your personal layout in HomeCheck before reordering it.');
        }
        $layout = $current['layout'];
        $order = $arguments['tileIds'];
        $available = array_column($layout['items'], null, 'id');
        if (count($order) !== count($available) || count($order) !== count(array_unique($order))
            || array_diff($order, array_keys($available)) !== []) {
            throw new \InvalidArgumentException('Send every current top-level tile ID exactly once.');
        }
        $layout['items'] = array_map(static fn (string $id): array => $available[$id], $order);
        $labels = array_column($current['tiles'], null, 'id');
        return [
            'layout' => $layout,
            'before' => $current['tiles'],
            'after' => array_map(static fn (string $id): array => $labels[$id], $order),
        ];
    }

    public function apply(array $state, string $uid): array {
        try {
            $saved = $this->native->layout()->saveForUser($uid, $state['layout']);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\HomeCheck\\Exception\\DomainException')) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
            throw $failure;
        }
        $expected = $state['layout'];
        $expected['revision']++;
        if ($saved['layout'] != $expected || ($saved['apporderSynced'] ?? false) !== true) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return ['layout' => [
            'revision' => $expected['revision'],
            'items' => $state['after'],
        ]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertReadAccess($uid);
    }
}
