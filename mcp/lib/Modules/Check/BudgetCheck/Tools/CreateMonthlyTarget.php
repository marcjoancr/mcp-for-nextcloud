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
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckTargets;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class CreateMonthlyTarget implements WriteTool {
	public function __construct(
		private CheckLocalWrite $writes,
		private BudgetCheckTargets $targets,
	) {}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'budgetcheck',
			'budgetcheck_create_monthly_target',
			'create',
			'Add one positive target for an active category in a BudgetCheck household workspace after reviewing its confirmation plan.',
			[
				'workspaceId' => BudgetCheckQuery::workspaceId(),
				'categoryId' => ['type' => 'integer', 'minimum' => 1],
				'yearMonth' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}$'],
				'plannedMinor' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 9999999999999, 'description' => 'Positive amount in the workspace currency minor units.'],
			],
			['workspaceId', 'categoryId', 'yearMonth', 'plannedMinor'],
		);
	}

	public function preview(array $arguments, ToolContext $context): array {
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->targets->snapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array {
		$result = $this->writes->execute(
			self::definition(),
			$arguments,
			$context->userId,
			$this->targets->snapshot(...),
			$this->targets->apply(...),
			$this->targets->authorize(...),
			$this->targets->references(...),
		);
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
