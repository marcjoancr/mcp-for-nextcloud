<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class SurveyCheckPlanRenderer {
    public static function draft(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['title'])) {
            return null;
        }
        $lines = ['Create private survey draft ' . PlanText::quoted($after['title']), 'Results visibility · owner'];
        if (isset($after['description']) && $after['description'] !== '') {
            $lines[] = 'Description · ' . PlanText::quoted($after['description']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
