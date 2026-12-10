<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Check\BudgetCheck;

use OCA\Mcp\Modules\Check\BudgetCheck\Tools\CreateRecurringIncome;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\MaterializeRecurringOccurrences;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\PreviewRecurringOccurrences;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\UpdateRecurringIncome;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckRecurringRules;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

final class BudgetCheckRecurringOccurrenceToolsTest extends TestCase {
	public function testIncomeRuleDefinitionsKeepDirectionAndModeExplicit(): void {
		$create = CreateRecurringIncome::definition()->toArray();
		$update = UpdateRecurringIncome::definition()->toArray();

		self::assertSame('budgetcheck_create_recurring_income', $create['name']);
		self::assertContains('workspaceId', $create['inputSchema']['required']);
		self::assertSame(['plan', 'book'], $create['inputSchema']['properties']['postingMode']['enum']);
		self::assertSame('budgetcheck_update_recurring_income', $update['name']);
		self::assertSame(['workspaceId', 'ruleId'], $update['inputSchema']['required']);
	}

	public function testOccurrencePreviewIsReadOnlyAndMaterializationRequiresAnExplicitBound(): void {
		$preview = PreviewRecurringOccurrences::definition()->toArray();
		$materialize = MaterializeRecurringOccurrences::definition()->toArray();

		self::assertSame('read', $preview['operation']);
		self::assertSame(['workspaceId', 'ruleId'], $preview['inputSchema']['required']);
		self::assertSame('create', $materialize['operation']);
		self::assertSame(['workspaceId', 'ruleId', 'through'], $materialize['inputSchema']['required']);
		self::assertArrayNotHasKey('asPlanned', $materialize['inputSchema']['properties']);
	}

	public function testIncomeCreationSnapshotSelectsAnIncomeCategoryAndKeepsIncomeDirection(): void {
		$native = new BudgetCheckNativeServices(static function (string $service): object {
			return match ($service) {
				'OCA\\BudgetCheck\\Service\\AccessControlService' => new class {
					public function canUseApp(string $uid): bool { return true; }
					public function forgetPrivacyModeCache(int $id): void {}
				},
				'OCA\\BudgetCheck\\Service\\WorkspaceService' => new class {
					public function getForUser(int $id, string $uid): array {
						return ['id' => $id, 'name' => 'Income', 'role' => 'manager', 'currencyCode' => 'EUR', 'currencyDecimals' => 2];
					}
				},
				'OCA\\BudgetCheck\\Service\\CategoryService' => new class {
					public function loadForWorkspace(int $categoryId, int $workspaceId): array {
						return ['id' => $categoryId, 'name' => 'Salary', 'type' => 'income', 'isActive' => true];
					}
				},
				default => new \stdClass(),
			};
		});
		$user = $this->createStub(IUser::class);
		$user->method('isEnabled')->willReturn(true);
		$users = $this->createStub(IUserManager::class);
		$users->method('get')->willReturn($user);
		$apps = $this->createStub(IAppManager::class);
		$apps->method('isEnabledForUser')->willReturn(true);
		$apps->method('isInstalled')->willReturn(true);
		$apps->method('getAppVersion')->willReturn(BudgetCheckNativeServices::VERSION);
		$rules = new BudgetCheckRecurringRules(new BudgetCheckAccess($apps, $users, $native), $native);

		$snapshot = $rules->createIncomeSnapshot([
			'workspaceId' => 4,
			'categoryId' => 8,
			'title' => 'Salary',
			'amountMinor' => 250000,
			'frequency' => 'monthly',
			'startDate' => '2026-01-31',
		], 'manager', false);

		self::assertSame('income', $snapshot['after']['direction']);
		self::assertSame(8, $snapshot['target']['categoryId']);
		self::assertSame(250000, $snapshot['after']['amountMinor']);
	}
}
