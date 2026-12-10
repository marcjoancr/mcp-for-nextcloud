<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ProjectCheckBillingTransitionRenderer {
    public function renderBatch(array $plan): string {
        $lines = ['Review time entry billing in ProjectCheck project #' . (int)($plan['projectId'] ?? 0)];
        foreach ($plan['entries'] ?? [] as $entry) {
            $before = $entry['before'];
            $lines[] = '#' . (int)$entry['target']['timeEntryId'] . ' · ' . PlanText::inline($before['date'])
                . ' · ' . PlanText::inline((string)$before['hours']) . ' h · '
                . PlanText::inline($before['billingStatus']) . ' → ' . PlanText::inline($entry['after']['billingStatus']);
        }
        $lines[] = Translator::t('ProjectCheck billing status does not establish that a payment occurred.');
        return implode("\n", $lines);
    }

	public function render(array $plan): ?string {
		$target = $plan['target'] ?? [];
		$before = $plan['before'] ?? [];
		$after = $plan['after'] ?? [];
		if (!isset($target['timeEntryId'], $before['billingStatus'], $after['billingStatus'])) {
			return null;
		}
		$lines = [Translator::t('Change billing status for ProjectCheck time entry ID %s.', [
			PlanText::inline((string)$target['timeEntryId']),
		])];
		foreach ([
			'userId' => Translator::t('Team member'),
			'date' => Translator::t('Work date'),
			'hours' => Translator::t('Recorded hours'),
			'hourlyRate' => Translator::t('Recorded hourly rate'),
		] as $field => $label) {
			if (array_key_exists($field, $before)) {
				$lines[] = $label . ': ' . PlanText::inline((string)$before[$field]);
			}
		}
		$lines[] = Translator::t('Billing status: %s → %s', [
			PlanText::inline((string)$before['billingStatus']),
			PlanText::inline((string)$after['billingStatus']),
		]);
		$lines[] = Translator::t('ProjectCheck billing status does not establish that a payment occurred.');
		$operation = $plan['operation_id'] ?? '';
		if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
			$lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
		}
		return implode("\n\n", $lines);
	}
}
