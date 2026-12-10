<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckBillingTransitions;

final class ChangeTimeEntryBillingStatus implements WriteTool {
	public function __construct(
		private CheckLocalWrite $writes,
		private ProjectCheckBillingTransitions $transitions,
	) {}

	public static function definition(): ToolDefinition {
		return ProjectCheckDefinitions::build(
			'projectcheck_change_time_entry_billing_status',
			'edit',
			'Change one accessible ProjectCheck time entry billing marker after reviewing its exact current status. Marking paid records only ProjectCheck billing status and is not payment evidence.',
			[
				'timeEntryId' => ['type' => 'integer', 'minimum' => 1],
				'expectedBillingStatus' => ['type' => 'string', 'enum' => ['open', 'invoiced', 'paid', 'excluded']],
				'targetBillingStatus' => ['type' => 'string', 'enum' => ['open', 'invoiced', 'paid', 'excluded']],
			],
			['timeEntryId', 'expectedBillingStatus', 'targetBillingStatus'],
		);
	}

	public function preview(array $arguments, ToolContext $context): array {
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->transitions->snapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array {
		$result = $this->writes->execute(
			self::definition(), $arguments, $context->userId,
			$this->transitions->snapshot(...),
			$this->transitions->apply(...),
			$this->transitions->authorize(...),
			$this->transitions->references(...),
		);
		$this->transitions->publishCommitted($result, $context->userId);
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
