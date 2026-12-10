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

final class MaterializeRecurringOccurrences implements WriteTool {
	public function __construct(private CheckLocalWrite $writes, private BudgetCheckRecurringRules $rules) {}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'budgetcheck', 'budgetcheck_materialize_recurring_occurrences', 'create',
			'Explicitly materialise native recurring occurrences through a date after reviewing the plan. Plan mode creates planned placeholders; book mode creates real ledger entries. Materialisation does not itself mean income was received or an expense was paid.',
			[
				'workspaceId' => BudgetCheckQuery::workspaceId(),
				'ruleId' => ['type' => 'integer', 'minimum' => 1],
				'through' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
			],
			['workspaceId', 'ruleId', 'through'],
		);
	}

	public function preview(array $arguments, ToolContext $context): array {
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->rules->materializeSnapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array {
		$result = $this->writes->execute(
			self::definition(), $arguments, $context->userId,
			$this->rules->materializeSnapshot(...), $this->rules->materialize(...),
			$this->rules->authorizeMaterialization(...), $this->rules->materializationReferences(...),
		);
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
