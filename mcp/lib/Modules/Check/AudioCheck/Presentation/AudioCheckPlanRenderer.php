<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class AudioCheckPlanRenderer {
    public static function playlist(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['name'], $after['ownerUid'])) {
            return null;
        }
        $lines = [
            'Empty personal playlist ' . PlanText::quoted($after['name']),
            'Owner · ' . PlanText::quoted($after['ownerUid']),
        ];
        return self::render($lines, $plan);
    }

    private static function render(array $lines, array $plan): string {
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function rename(array $plan): ?string {
        if (!isset($plan['playlist']['name'], $plan['after']['name'])) {
            return null;
        }
        return self::render([
            'Rename playlist ' . PlanText::quoted($plan['playlist']['name']),
            'New name · ' . PlanText::quoted($plan['after']['name']),
        ], $plan);
    }

    public static function track(array $plan): ?string {
        if (!isset($plan['playlist']['name'], $plan['file']['name'], $plan['file']['id'])) {
            return null;
        }
        return self::render([
            'Add ' . PlanText::quoted($plan['file']['name']) . ' (file ID ' . $plan['file']['id'] . ')',
            'Playlist · ' . PlanText::quoted($plan['playlist']['name']),
        ], $plan);
    }
}
