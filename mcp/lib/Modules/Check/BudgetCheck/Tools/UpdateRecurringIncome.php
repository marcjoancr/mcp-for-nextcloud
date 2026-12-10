<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckRecurringRules;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class UpdateRecurringIncome implements WriteTool {
	public function __construct(private CheckLocalWrite $writes, private BudgetCheckRecurringRules $rules) {}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'budgetcheck', 'budgetcheck_update_recurring_income', 'edit',
			'Edit or pause an income recurrence rule after reviewing its confirmation plan.',
			[
				'workspaceId' => BudgetCheckQuery::workspaceId(),
				'ruleId' => ['type' => 'integer', 'minimum' => 1],
				'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
				'amountMinor' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999999999999],
				'frequency' => ['type' => 'string', 'enum' => ['monthly', 'quarterly', 'yearly', 'custom_interval']],
				'intervalCount' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 36],
				'startDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
				'endDate' => ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
				'nextDueDate' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
				'postingMode' => ['type' => 'string', 'enum' => ['plan', 'book']],
				'isActive' => ['type' => 'boolean'],
			],
			['workspaceId', 'ruleId'],
		);
	}

	public function preview(array $arguments, ToolContext $context): array {
		$snapshot = fn (array $args, string $uid, bool $lock): array => $this->rules->updateSnapshot($args, $uid, $lock, 'income');
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $snapshot);
	}

	public function execute(array $arguments, ToolContext $context): array {
		$snapshot = fn (array $args, string $uid, bool $lock): array => $this->rules->updateSnapshot($args, $uid, $lock, 'income');
		$apply = fn (array $state, string $uid): array => $this->rules->update($state, $uid, 'income');
		$authorize = function (array $args, string $uid, array $refs): void {
			$this->rules->authorizeUpdate($args, $uid, $refs, 'income');
		};
		$result = $this->writes->execute(self::definition(), $arguments, $context->userId, $snapshot, $apply, $authorize, $this->rules->references(...));
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
