<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class CustomerCheckPlanRenderer {
    public function render(array $plan): ?string {
        if (!isset($plan['workspace']['name'], $plan['workspace']['id'], $plan['after']) || $plan['after'] === []) {
            return null;
        }
        $lines = [Translator::t('Workspace %s (ID %s).', [
            PlanText::quoted((string)$plan['workspace']['name']), PlanText::inline((string)$plan['workspace']['id']),
        ])];
        if (isset($plan['company']['name'], $plan['company']['id'])) {
            $lines[] = Translator::t('Company %s (ID %s).', [
                PlanText::quoted((string)$plan['company']['name']), PlanText::inline((string)$plan['company']['id']),
            ]);
        }
        if (isset($plan['before']['id'])) {
            $recordName = $plan['before']['title'] ?? $plan['before']['name'] ?? '';
            $lines[] = Translator::t('Record %s (ID %s).', [
                PlanText::quoted((string)$recordName), PlanText::inline((string)$plan['before']['id']),
            ]);
        }

        $changes = [];
        foreach ($plan['after'] as $field => $value) {
            $label = PlanText::inline(ucfirst(strtolower(preg_replace('/([a-z])([A-Z])/', '$1 $2', $field) ?? $field)));
            $after = self::renderValue($value);
            $changes[] = '- ' . $label . ' · ' . (array_key_exists($field, $plan['before'] ?? [])
                ? self::renderValue($plan['before'][$field]) . ' → ' . $after
                : $after);
        }
        $lines[] = implode("\n", $changes);
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
        }
        return implode("\n\n", $lines);
    }

    private static function renderValue(mixed $value): string {
        return match (true) {
            $value === null => '∅',
            is_bool($value) => $value ? Translator::t('yes') : Translator::t('no'),
            is_string($value) => PlanText::quoted($value),
            is_array($value) => PlanText::quoted(json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
            is_scalar($value) => PlanText::inline((string)$value),
            default => '',
        };
    }
}
