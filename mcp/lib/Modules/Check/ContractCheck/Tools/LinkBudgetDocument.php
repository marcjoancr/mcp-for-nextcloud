<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckBudgetDocumentLinks;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class LinkBudgetDocument implements WriteTool
{
	public function __construct(
		private CheckLocalWrite $writes,
		private ContractCheckBudgetDocumentLinks $links,
	) {
	}

	public static function definition(): ToolDefinition
	{
		$definition = ContractCheckDefinitions::build(
			'contractcheck_link_budget_document',
			'edit',
			'Link one exact BudgetCheck economic document and optional existing allocation to one ContractCheck file after reviewing both native scopes. This copies no amount and creates no ledger movement.',
			[
				'contractId' => ['type' => 'integer', 'minimum' => 1],
				'contractDocumentId' => ['type' => 'integer', 'minimum' => 1],
				'budgetWorkspaceId' => ['type' => 'integer', 'minimum' => 1],
				'budgetDocumentId' => ['type' => 'integer', 'minimum' => 1],
				'allocationId' => ['type' => 'integer', 'minimum' => 1],
				'requestKey' => ['type' => 'string', 'minLength' => 16, 'maxLength' => 64, 'pattern' => '^[A-Za-z0-9._:-]+$'],
			],
			['contractId', 'contractDocumentId', 'budgetWorkspaceId', 'budgetDocumentId', 'requestKey'],
		);
		return new ToolDefinition($definition->name, $definition->module, $definition->operation,
			$definition->description, $definition->inputSchema, app: 'budgetcheck', grantAllOf: ['budgetcheck' => ['read'], 'files' => ['read']]);
	}

	public function preview(array $arguments, ToolContext $context): array
	{
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->linkSnapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array
	{
		$result = $this->writes->execute(
			self::definition(), $arguments, $context->userId,
			$this->links->linkSnapshot(...),
			$this->links->linkApply(...),
			$this->links->authorizeLink(...),
			$this->links->linkReferences(...),
		);
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
