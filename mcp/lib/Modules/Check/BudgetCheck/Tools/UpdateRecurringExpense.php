<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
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

final class UpdateRecurringExpense implements WriteTool {
	public function __construct(private CheckLocalWrite $writes, private BudgetCheckRecurringRules $rules) {
	}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'budgetcheck',
			'budgetcheck_update_recurring_expense',
			'edit',
			'Edit or pause a recurring expense rule in a BudgetCheck workspace you manage after reviewing its confirmation plan.',
			[
				'workspaceId' => BudgetCheckQuery::workspaceId(),
				'ruleId' => ['type' => 'integer', 'minimum' => 1],
				'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 180],
				'amountMinor' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999999999999],
				'frequency' => ['type' => 'string', 'enum' => ['monthly', 'quarterly', 'yearly', 'custom_interval']],
				'intervalCount' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 36],
				'startDate' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
				'endDate' => ['type' => ['string', 'null'], 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
				'nextDueDate' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
				'postingMode' => ['type' => 'string', 'enum' => ['plan', 'book']],
				'isActive' => ['type' => 'boolean'],
			],
			['workspaceId', 'ruleId'],
		);
	}

	public function preview(array $arguments, ToolContext $context): array {
		return $this->writes->preview(
			self::definition(),
			$arguments,
			$context->userId,
			$this->rules->updateSnapshot(...),
		);
	}

	public function execute(array $arguments, ToolContext $context): array {
		$result = $this->writes->execute(
			self::definition(),
			$arguments,
			$context->userId,
			$this->rules->updateSnapshot(...),
			$this->rules->update(...),
			$this->rules->authorizeUpdate(...),
			$this->rules->references(...),
		);
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
