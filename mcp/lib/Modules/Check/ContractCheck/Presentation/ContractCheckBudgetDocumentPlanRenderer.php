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

final class ContractCheckBudgetDocumentPlanRenderer
{
	public static function link(array $plan): ?string
	{
		$target = $plan['target'] ?? [];
		if (!isset($target['contractId'], $target['contractDocumentId'], $target['budgetWorkspaceId'], $target['budgetDocumentId'])) {
			return null;
		}
		$allocation = ($target['allocationId'] ?? null) === null ? Translator::t('No allocation') : (string)$target['allocationId'];
		return implode("\n\n", [
			Translator::t('Link ContractCheck document %s to BudgetCheck economic document %s.', [
				PlanText::inline((string)$target['contractDocumentId']),
				PlanText::inline((string)$target['budgetDocumentId']),
			]),
			Translator::t('Contract ID %s · BudgetCheck workspace ID %s · allocation ID %s.', [
				PlanText::inline((string)$target['contractId']),
				PlanText::inline((string)$target['budgetWorkspaceId']),
				PlanText::inline($allocation),
			]),
			Translator::t('This records exact references only. It copies no amount and creates no ledger movement.'),
		]);
	}

	public static function detach(array $plan): ?string
	{
		$target = $plan['target'] ?? [];
		$after = $plan['after'] ?? [];
		if (!isset($target['id'], $after['reason'])) { return null; }
		return implode("\n\n", [
			Translator::t('Detach ContractCheck to BudgetCheck relationship ID %s.', [PlanText::inline((string)$target['id'])]),
			Translator::t('Reason: %s', [PlanText::quoted((string)$after['reason'])]),
			Translator::t('The relationship IDs remain as history; no economic or file row is changed.'),
		]);
	}
}
