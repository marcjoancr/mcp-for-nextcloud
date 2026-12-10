<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class CostPartyPlanRenderer {
    public static function cost(array $plan): string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        $operation = isset($target['costId']) ? 'Update cost #' . (int)$target['costId'] : 'Add cost';
        $lines = [$operation . ' · ' . PlanText::quoted($after['label'] ?? ''),
            'Contract #' . (int)($target['contractId'] ?? 0) . ' · ' . PlanText::quoted($target['contractTitle'] ?? ''),
            'Amount · ' . (int)($after['amountCents'] ?? 0) . ' minor units ' . PlanText::inline($after['currency'] ?? ''),
            'Interval · ' . PlanText::inline($after['interval'] ?? ''),
            'Validity starts · ' . PlanText::inline($after['validFrom'] ?? 'unspecified'),
            'Validity ends · ' . PlanText::inline($after['validTo'] ?? 'unspecified')];
        return implode("\n", $lines);
    }

    public static function party(array $plan): string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        $operation = isset($target['partyId']) ? 'Update party #' . (int)$target['partyId'] : 'Create party';
        $lines = [$operation . ' · ' . PlanText::quoted($after['name'] ?? '')];
        foreach (['contactName' => 'Contact name', 'contactEmail' => 'Contact email', 'contactPhone' => 'Contact phone',
            'contactUid' => 'Nextcloud contact', 'address' => 'Address', 'notes' => 'Notes'] as $field => $label) {
            if (array_key_exists($field, $after)) {
                $lines[] = $label . ' · ' . ($after[$field] === null ? 'unspecified' : PlanText::quoted($after[$field]));
            }
        }
        return implode("\n", $lines);
    }
}
