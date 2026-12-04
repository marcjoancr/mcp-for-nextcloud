<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class BookingCheckPlanRenderer {
    public static function draft(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['title'], $after['type'], $after['currency'], $after['priceCents'], $after['vatBasisPoints'])) {
            return null;
        }
        $lines = [
            'Create unlisted offering draft ' . PlanText::quoted($after['title']),
            'Type · ' . PlanText::quoted($after['type']),
            'Price · ' . $after['priceCents'] . ' minor units ' . PlanText::quoted($after['currency']),
            'VAT · ' . $after['vatBasisPoints'] . ' basis points',
        ];
        if (isset($after['description']) && $after['description'] !== '') {
            $lines[] = 'Description · ' . PlanText::quoted($after['description']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function waitlistRemoval(array $plan): string {
        $id = $plan['waitlistEntryId'] ?? null;
        $state = $plan['state'] ?? null;
        if (!is_int($id) || !in_array($state, ['waiting', 'offered', 'notified'], true)) return 'Decline the selected BookingCheck waitlist entry after confirmation.';
        return 'Decline ' . PlanText::quoted((string)($plan['action'] ?? 'BookingCheck waitlist entry')) . ' entry ' . $id . ' (' . PlanText::quoted($state)
            . '). If it holds a seat, BookingCheck will release it, offer it to the next eligible person and queue the native notification email.';
    }
}
