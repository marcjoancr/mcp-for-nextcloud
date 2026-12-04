<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class TicketCheckPlanRenderer {
    public static function internalNote(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $note = $plan['note'] ?? [];
        if (!isset($target['number'], $target['title'], $note['content'])
            || !is_string($target['number']) || !is_string($target['title']) || !is_string($note['content'])) {
            return null;
        }

        $lines = [
            'Add an internal note to ' . PlanText::inline($target['number']) . ' · ' . PlanText::quoted($target['title']),
            'Note · ' . PlanText::quoted($note['content']),
            'Visibility · internal only; customers are not notified.',
        ];
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
