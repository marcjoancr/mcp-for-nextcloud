<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class BudgetCheckPlanRenderer {
	public function transactionUpdate(array $plan): ?string {
		$before = $plan['before'] ?? [];
		$after = $plan['after'] ?? [];
		if (!isset($before['transactionId'], $before['workspaceId'], $before['version'])) { return null; }
		$lines = [
			'Correct BudgetCheck transaction #' . PlanText::inline((string)$before['transactionId'])
				. ' in workspace #' . PlanText::inline((string)$before['workspaceId']),
			'Version · ' . PlanText::inline((string)$before['version']),
		];
		if (array_key_exists('title', $after)) { $lines[] = 'Title · ' . PlanText::quoted((string)$before['title']) . ' → ' . PlanText::quoted((string)$after['title']); }
		if (array_key_exists('notes', $after)) { $lines[] = 'Notes will ' . (($after['notes'] ?? '') === '' ? 'be cleared.' : 'be changed.'); }
		if (array_key_exists('amountMinor', $after)) {
			$decimals = max(0, min(4, (int)$before['currencyDecimals']));
			$factor = 10 ** $decimals;
			$format = static fn (int $minor): string => $decimals === 0
				? (string)$minor
				: intdiv($minor, $factor) . '.' . str_pad((string)($minor % $factor), $decimals, '0', STR_PAD_LEFT);
			$lines[] = 'Amount · ' . PlanText::inline($before['currencyCode'] . ' ' . $format((int)$before['amountMinor']))
				. ' → ' . PlanText::inline($before['currencyCode'] . ' ' . $format((int)$after['amountMinor']));
		}
		$operation = $plan['operation_id'] ?? '';
		if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.\d{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
			$lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
		}
		return implode("\n\n", $lines);
	}

	public function transaction(array $plan): ?string {
		$after = $plan['after'] ?? [];
		if (!isset($after['direction'], $after['bookingDate'], $after['amountMinor'], $after['currencyCode'], $after['currencyDecimals'], $after['title'], $after['categoryName'])) {
			return null;
		}
		$decimals = max(0, min(4, (int)$after['currencyDecimals']));
		$factor = 10 ** $decimals;
		$minor = (int)$after['amountMinor'];
		$amount = $decimals === 0
			? (string)$minor
			: intdiv($minor, $factor) . '.' . str_pad((string)($minor % $factor), $decimals, '0', STR_PAD_LEFT);
		$lines = [
			'Create a ' . PlanText::inline((string)$after['direction']) . ' transaction in ' . PlanText::quoted((string)$after['workspaceName']),
			'Amount · ' . PlanText::inline((string)$after['currencyCode'] . ' ' . $amount) . ' (' . PlanText::inline((string)$minor) . ' minor units)',
			'Category · ' . PlanText::quoted((string)$after['categoryName']) . ' · Date · ' . PlanText::inline((string)$after['bookingDate']),
			'Title · ' . PlanText::quoted((string)$after['title']),
		];
		if (($after['notes'] ?? null) !== null && $after['notes'] !== '') { $lines[] = 'Notes · ' . PlanText::quoted((string)$after['notes']); }
		$operation = $plan['operation_id'] ?? '';
		if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.\d{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
			$lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
		}
		return implode("\n\n", $lines);
	}

	public function render(array $plan): ?string {
		$target = $plan['target'] ?? [];
		$after = $plan['after'] ?? [];
		$planned = $after['planned'] ?? [];
		if (!isset($target['workspaceId'], $target['workspaceName'], $target['categoryId'], $target['categoryName'],
			$after['yearMonth'], $planned['decimal'], $planned['currency'], $planned['minor'])) {
			return null;
		}
		$lines = [
			Translator::t('Household workspace %s (ID %s).', [
				PlanText::quoted($target['workspaceName']),
				PlanText::inline((string)$target['workspaceId']),
			]),
			Translator::t('Add a %s target of %s (%s minor units) for %s.', [
				PlanText::quoted($target['categoryName']),
				PlanText::inline($planned['currency'] . ' ' . $planned['decimal']),
				PlanText::inline((string)$planned['minor']),
				PlanText::quoted($after['yearMonth']),
			]),
		];
		$operation = $plan['operation_id'] ?? '';
		if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.\d{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
			$lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
		}
		return implode("\n\n", $lines);
	}
}
