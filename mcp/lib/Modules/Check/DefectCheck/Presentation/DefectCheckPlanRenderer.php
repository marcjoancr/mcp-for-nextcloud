<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class DefectCheckPlanRenderer {
    public static function submission(array $plan): ?string {
        if (!isset($plan['slug'], $plan['schemaVersion'], $plan['answers'])) {
            return null;
        }
        $lines = ['Submit a report to form ' . PlanText::quoted($plan['slug']) . ' and create its linked TicketCheck ticket.',
            'Form revision · ' . PlanText::inline((string)$plan['schemaVersion'])];
        foreach ($plan['answers'] as $key => $answer) {
            $value = is_string($answer) ? $answer : json_encode($answer, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $lines[] = PlanText::inline((string)$key) . ' · ' . PlanText::quoted($value);
        }
        return implode("\n\n", $lines);
    }
}
