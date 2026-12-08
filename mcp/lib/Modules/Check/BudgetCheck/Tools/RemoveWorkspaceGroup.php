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
use OCA\Mcp\Modules\Check\BudgetCheck\Writing\BudgetCheckMembers;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class RemoveWorkspaceGroup implements WriteTool {
	public function __construct(private CheckLocalWrite $writes, private BudgetCheckMembers $members) {
	}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'budgetcheck',
			'budgetcheck_remove_workspace_group',
			'delete',
			'Remove a Nextcloud group from a BudgetCheck workspace after reviewing its confirmation plan.',
			[
				'workspaceId' => BudgetCheckQuery::workspaceId(),
				'memberId' => ['type' => 'integer', 'minimum' => 1],
			],
			['workspaceId', 'memberId'],
		);
	}

	public function preview(array $arguments, ToolContext $context): array {
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->members->removeGroupSnapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array {
		$result = $this->writes->execute(
			self::definition(),
			$arguments,
			$context->userId,
			$this->members->removeGroupSnapshot(...),
			$this->members->removeGroup(...),
			$this->members->authorize(...),
			$this->members->references(...),
		);
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
