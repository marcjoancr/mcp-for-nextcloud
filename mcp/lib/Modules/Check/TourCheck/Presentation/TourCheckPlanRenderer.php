<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class TourCheckPlanRenderer {
    public static function incident(array $plan): string {
        $draft = $plan['draft'] ?? $plan['state'] ?? $plan;
        $text = sprintf('Submit incident to TourCheck site %d: %s (%s). Native compliance journaling and configured Flow rules will run%s.',
            (int)($draft['site_id'] ?? $draft['siteId'] ?? 0), PlanText::quoted((string)($draft['category'] ?? 'incident')), PlanText::quoted((string)($draft['severity'] ?? 'unknown')),
            ($draft['severity'] ?? '') === 'critical' ? '; supervisors will be notified for critical severity' : '');
        if (isset($draft['note'])) $text .= ' Incident note · ' . PlanText::quoted((string)$draft['note']);
        return $text;
    }
}
