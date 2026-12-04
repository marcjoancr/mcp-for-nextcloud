<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class HealthCheckPlanRenderer {
    public static function timedMute(array $plan): ?string {
        if (!isset($plan['fingerprint'], $plan['durationMinutes'], $plan['reason'])) {
            return null;
        }
        $previous = $plan['previousExpiresAt'] ?? null;
        return implode("\n\n", [
            'Suppress future matches for HealthCheck fingerprint ' . PlanText::inline($plan['fingerprint']) . '.',
            'Duration · ' . PlanText::inline((string)$plan['durationMinutes']) . ' minutes from confirmation.',
            'Previous expiry · ' . (is_int($previous) ? gmdate('Y-m-d H:i:s', $previous) . ' UTC' : 'none'),
            'Reason · ' . PlanText::quoted($plan['reason']),
            'Queued notifications keep their original delivery rules.',
        ]);
    }
}
