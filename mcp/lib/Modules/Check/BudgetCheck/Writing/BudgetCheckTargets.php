<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

/** Limits budget writes to a new target for one existing category. */
final class BudgetCheckTargets {
	private const MAX_PLANNED_MINOR = 9_999_999_999_999;
	private Closure $workspaceLock;

	/** @param null|Closure(IDBConnection, int):void $workspaceLock */
	public function __construct(
		private BudgetCheckAccess $access,
		private BudgetCheckNativeServices $native,
		private IDBConnection $db,
		?Closure $workspaceLock = null,
	) {
		$this->workspaceLock = $workspaceLock ?? static function (IDBConnection $db, int $workspaceId): void {
			$class = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
			$class::acquire($db, $workspaceId);
		};
	}

	/** @return array<string, mixed> */
	public function snapshot(array $arguments, string $uid, bool $lock): array {
		$workspaceId = $arguments['workspaceId'];
		$categoryId = $arguments['categoryId'];
		$month = self::month($arguments['yearMonth']);
		$plannedMinor = $arguments['plannedMinor'];
		if ($plannedMinor < 1 || $plannedMinor > self::MAX_PLANNED_MINOR) {
			throw new \InvalidArgumentException('plannedMinor must be between 1 and 9999999999999.');
		}

		$workspace = $this->access->managerWorkspace($workspaceId, $uid);
		$this->assertWritableHousehold($workspace);
		if ($lock) {
			($this->workspaceLock)($this->db, $workspaceId);
			// Membership and manager status can change while waiting for the lock.
			$workspace = $this->access->managerWorkspace($workspaceId, $uid);
			$this->assertWritableHousehold($workspace);
		}

		$category = $this->category($categoryId, $workspaceId);
		$this->assertUsableCategory($category);
		if ($this->native->snapshots()->isMonthClosed($workspaceId, $month)) {
			throw new ToolFailure(ToolFailure::CONFLICT);
		}
		$budgets = $this->native->budgets()->listForMonth($workspaceId, $uid, $month, $workspace['currencyCode']);
		foreach ($budgets as $budget) {
			if (($budget['categoryId'] ?? null) === $categoryId) {
				throw new ToolFailure(ToolFailure::CONFLICT);
			}
		}

		$planned = self::money($plannedMinor, $workspace['currencyCode'], $workspace['currencyDecimals']);
		return [
			'target' => [
				'workspaceId' => $workspaceId,
				'workspaceName' => (string)$workspace['name'],
				'categoryId' => $categoryId,
				'categoryName' => (string)$category['name'],
			],
			'after' => [
				'yearMonth' => $month,
				'categoryId' => $categoryId,
				'plannedMinor' => $plannedMinor,
				'planned' => $planned,
			],
		];
	}

	/** @return array<string, mixed> */
	public function apply(array $state, string $uid): array {
		$target = $state['target'];
		$after = $state['after'];
		$workspace = $this->access->managerWorkspace($target['workspaceId'], $uid);
		$this->assertWritableHousehold($workspace);
		$rows = $this->native->budgets()->bulkUpsert(
			$target['workspaceId'],
			$uid,
			$after['yearMonth'],
			[['categoryId' => $after['categoryId'], 'plannedMinor' => $after['plannedMinor']]],
			$workspace,
		);
		foreach ($rows as $row) {
			if (($row['categoryId'] ?? null) === $after['categoryId']) {
				return ['target' => [
					'workspaceId' => $target['workspaceId'],
					'categoryId' => $after['categoryId'],
					'budgetId' => $row['id'] ?? null,
					'yearMonth' => $after['yearMonth'],
					'planned' => $row['planned'] ?? null,
				]];
			}
		}
		throw new \LogicException('BudgetCheck did not return the created monthly target.');
	}

	/** @param array<string, int> $privateRefs */
	public function authorize(array $arguments, string $uid, array $privateRefs): void {
		if ((isset($privateRefs['budgetcheck_workspace_id']) && $privateRefs['budgetcheck_workspace_id'] !== $arguments['workspaceId'])
			|| (isset($privateRefs['budgetcheck_category_id']) && $privateRefs['budgetcheck_category_id'] !== $arguments['categoryId'])) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		$workspaceId = $privateRefs['budgetcheck_workspace_id'] ?? $arguments['workspaceId'];
		$categoryId = $privateRefs['budgetcheck_category_id'] ?? $arguments['categoryId'];
		$workspace = $this->access->managerWorkspace($workspaceId, $uid);
		$this->assertWritableHousehold($workspace);
		$category = $this->category($categoryId, $workspaceId);
		$this->assertUsableCategory($category);

		if (isset($privateRefs['budgetcheck_budget_id'])) {
			$rows = $this->native->budgets()->listForMonth(
				$workspaceId,
				$uid,
				self::month($arguments['yearMonth']),
				$workspace['currencyCode'],
			);
			foreach ($rows as $row) {
				if (($row['id'] ?? null) === $privateRefs['budgetcheck_budget_id']
					&& ($row['categoryId'] ?? null) === $categoryId) {
					return;
				}
			}
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
	}

	/** @return array<string, int> */
	public function references(array $result): array {
		$target = $result['target'] ?? [];
		$workspaceId = $target['workspaceId'] ?? null;
		$categoryId = $target['categoryId'] ?? null;
		$budgetId = $target['budgetId'] ?? null;
		if (!is_int($workspaceId) || $workspaceId < 1 || !is_int($categoryId) || $categoryId < 1
			|| !is_int($budgetId) || $budgetId < 1) {
			throw new \LogicException('BudgetCheck did not return valid monthly target references.');
		}
		return [
			'budgetcheck_workspace_id' => $workspaceId,
			'budgetcheck_category_id' => $categoryId,
			'budgetcheck_budget_id' => $budgetId,
		];
	}

	/** @return array<string, mixed> */
	private function category(int $categoryId, int $workspaceId): array {
		$category = $this->native->categories()->loadForWorkspace($categoryId, $workspaceId);
		if (!is_array($category)) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		return $category;
	}

	private function assertWritableHousehold(array $workspace): void {
		if (($workspace['type'] ?? null) !== 'household') {
			throw new \InvalidArgumentException('Monthly targets require a household workspace.');
		}
		if (($workspace['isActive'] ?? false) !== true || ($workspace['isClosed'] ?? false) === true) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
		if (!is_string($workspace['currencyCode'] ?? null) || !preg_match('/^[A-Z]{3}$/D', $workspace['currencyCode'])
			|| !is_int($workspace['currencyDecimals'] ?? null) || $workspace['currencyDecimals'] < 0 || $workspace['currencyDecimals'] > 6) {
			throw new \LogicException('BudgetCheck returned invalid household currency metadata.');
		}
	}

	private function assertUsableCategory(array $category): void {
		if (($category['isActive'] ?? false) !== true) {
			throw new \InvalidArgumentException('Choose an active BudgetCheck category.');
		}
		if (!in_array($category['type'] ?? null, ['income', 'expense'], true)) {
			throw new \InvalidArgumentException('Choose a supported income or expense category.');
		}
		if (($category['groupKey'] ?? null) === '_bc_internal_uncategorized') {
			throw new \InvalidArgumentException('Monthly targets cannot use the system Uncategorized category.');
		}
	}

	private static function month(string $value): string {
		if (preg_match('/^(\d{4})-(\d{2})$/D', $value, $parts) !== 1
			|| (int)$parts[1] < 1 || (int)$parts[2] < 1 || (int)$parts[2] > 12) {
			throw new \InvalidArgumentException('Use a valid YYYY-MM month.');
		}
		return $value;
	}

	/** @return array{minor:int, currency:string, decimal:string, decimals:int} */
	private static function money(int $minor, string $currency, int $decimals): array {
		$digits = (string)$minor;
		if ($decimals === 0) {
			$decimal = $digits;
		} else {
			$digits = str_pad($digits, $decimals + 1, '0', STR_PAD_LEFT);
			$decimal = substr($digits, 0, -$decimals) . '.' . substr($digits, -$decimals);
		}
		return ['minor' => $minor, 'currency' => $currency, 'decimal' => $decimal, 'decimals' => $decimals];
	}
}
