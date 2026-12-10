<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckRecurringRules;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class PreviewRecurringOccurrences implements Tool {
	public function __construct(private BudgetCheckRecurringRules $rules) {}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'budgetcheck', 'budgetcheck_preview_recurring_occurrences', 'read',
			'Preview native recurring occurrences and identify pending, already generated, or closed-month occurrences. This does not create ledger entries.',
			[
				'workspaceId' => BudgetCheckQuery::workspaceId(),
				'ruleId' => ['type' => 'integer', 'minimum' => 1],
				'through' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
			],
			['workspaceId', 'ruleId'],
		);
	}

	public function execute(array $arguments, ToolContext $context): array {
		$data = $this->rules->previewOccurrences($arguments, $context->userId);
		return ToolResult::structured(ToolResult::json($data)['content'][0]['text'], $data);
	}
}
