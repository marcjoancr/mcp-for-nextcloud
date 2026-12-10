<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class AssetPlanRenderer {
    public static function render(array $plan): string {
        $kind = $plan['kind'] ?? '';
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        $details = $kind === 'create' ? ($after['details'] ?? []) : $after;
        $name = $details['name'] ?? $target['name'] ?? '';
        $lines = [match ($kind) {
            'create' => 'Register serialized asset',
            'updateDetails' => 'Update asset details',
            'setOwners' => 'Update asset ownership',
            'updateCustody' => 'Update asset custody',
            'changeStatus' => 'Update asset status',
            default => 'Review asset',
        } . ' · ' . PlanText::quoted($name)];
        if (isset($target['assetKey'])) {
            $lines[] = 'Asset · ' . PlanText::code($target['assetKey']) . ' · revision ' . (int)($plan['before']['revision'] ?? 0);
        }
        if ($kind === 'create' || $kind === 'updateDetails') {
            foreach (['assetTag' => 'Asset tag', 'serialNumber' => 'Serial number', 'acquiredOn' => 'Acquired on',
                'warrantyUntil' => 'Warranty until', 'description' => 'Description'] as $field => $label) {
                if (array_key_exists($field, $details)) {
                    $lines[] = $label . ' · ' . ($details[$field] === null ? 'unspecified' : PlanText::quoted($details[$field]));
                }
            }
        }
        $owners = match ($kind) {
            'create' => $after['owners'] ?? [],
            'setOwners' => $after,
            default => [],
        };
        foreach ($owners as $owner) {
            $identity = $owner['companyName'] ?? 'Person #' . (int)$owner['personId'];
            $lines[] = 'Owner · ' . PlanText::quoted($identity) . ' · ' . (int)$owner['shareBps'] . ' / 10000';
        }
        $custody = $kind === 'create' ? ($after['custody'] ?? []) : ($kind === 'updateCustody' ? $after : []);
        if ($custody !== []) {
            $identity = $custody['companyName'] ?? (isset($custody['personId']) ? 'Person #' . (int)$custody['personId'] : 'unassigned');
            $lines[] = 'Custody · ' . PlanText::quoted($identity);
            $lines[] = 'Location · ' . (isset($custody['locationId']) ? '#' . (int)$custody['locationId'] : 'unassigned');
        }
        if ($kind === 'changeStatus') {
            $lines[] = 'Status · ' . PlanText::inline($after['status'] ?? '');
        }
        return implode("\n", $lines);
    }
}
