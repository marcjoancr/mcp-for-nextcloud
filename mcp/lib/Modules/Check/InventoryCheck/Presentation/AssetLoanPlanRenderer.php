<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class AssetLoanPlanRenderer
{
	public static function loan(array $plan): ?string
	{
		$target = $plan['target'] ?? [];
		$after = $plan['after'] ?? [];
		$borrower = $after['borrower'] ?? [];
		if (!isset($target['assetId'], $target['name'], $borrower['kind'])) { return null; }
		$name = (string)($after['borrowerName'] ?? ($borrower['kind'] === 'person' ? ('Person #' . (string)($borrower['personId'] ?? '')) : (string)($borrower['companyName'] ?? '')));
		return implode("\n\n", [
			Translator::t('Loan serialized asset %s (ID %s) to %s.', [PlanText::quoted((string)$target['name']), PlanText::inline((string)$target['assetId']), PlanText::quoted($name)]),
			Translator::t('Due date: %s', [PlanText::inline((string)($after['dueOn'] ?? Translator::t('Not specified')))]),
			Translator::t('Ownership remains unchanged. This updates custodian history and creates no stock movement.'),
		]);
	}

	public static function returnLoan(array $plan): ?string
	{
		$target = $plan['target'] ?? [];
		$before = $plan['before'] ?? [];
		if (!isset($target['loanId'], $target['assetId'], $before['loan']['borrower']['nameSnapshot'])) { return null; }
		return implode("\n\n", [
			Translator::t('Record return of asset loan %s for asset ID %s from %s.', [PlanText::inline((string)$target['loanId']), PlanText::inline((string)$target['assetId']), PlanText::quoted((string)$before['loan']['borrower']['nameSnapshot'])]),
			Translator::t('Restore the saved prior custodian. This creates no stock movement.'),
		]);
	}
}
