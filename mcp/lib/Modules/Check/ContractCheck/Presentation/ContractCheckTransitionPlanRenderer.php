<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ContractCheckTransitionPlanRenderer
{
	public static function render(array $plan): ?string
	{
		$action = $plan['action'] ?? null;
		if (!is_string($action) || !isset($plan['target']['id'], $plan['target']['title'], $plan['target']['revision'], $plan['before']['status'], $plan['after']['status'])) {
			return null;
		}
		$target = [PlanText::quoted((string)$plan['target']['title']), PlanText::inline((string)$plan['target']['id'])];
		$summary = match ($action) {
			'contractcheck_activate_contract' => Translator::t('Activate contract %s (ID %s).', $target),
			'contractcheck_terminate_contract' => Translator::t('Terminate contract %s (ID %s).', $target),
			'contractcheck_archive_contract' => Translator::t('Archive contract %s (ID %s).', $target),
			'contractcheck_reopen_contract' => Translator::t('Reopen contract %s (ID %s).', $target),
			default => null,
		};
		if ($summary === null) {
			return null;
		}
		$lines = [
			$summary,
			Translator::t('Status') . ' · ' . PlanText::inline((string)$plan['before']['status'] . ' → ' . (string)$plan['after']['status']),
			Translator::t('Revision') . ' · ' . PlanText::inline((string)$plan['target']['revision']),
		];
		if ($action === 'contractcheck_terminate_contract') {
			$lines[] = Translator::t('Effective termination date') . ' · ' . PlanText::inline((string)($plan['after']['terminatedAt'] ?? ''));
		}
		$deadline = $plan['before']['schedule']['deadline'] ?? null;
		if (is_array($deadline)) {
			$lines[] = Translator::t('Cancellation deadline') . ' · ' . PlanText::inline((string)($deadline['cancelBy'] ?? 'none'));
			$lines[] = Translator::t('Renewal effective date') . ' · ' . PlanText::inline((string)($deadline['effectiveAt'] ?? 'none'));
		}
		$operation = $plan['operation_id'] ?? '';
		if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
			$lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
		}
		return implode("\n\n", $lines);
	}
}
