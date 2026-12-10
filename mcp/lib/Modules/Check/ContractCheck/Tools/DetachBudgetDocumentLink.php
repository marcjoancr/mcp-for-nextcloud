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

final class DetachBudgetDocumentLink implements WriteTool
{
	public function __construct(
		private CheckLocalWrite $writes,
		private ContractCheckBudgetDocumentLinks $links,
	) {
	}

	public static function definition(): ToolDefinition
	{
		$definition = ContractCheckDefinitions::build(
			'contractcheck_detach_budget_document_link', 'edit',
			'Detach one exact ContractCheck to BudgetCheck reference after confirmation. The link IDs and reason remain as history; no economic or file row is changed.',
			[
				'linkId' => ['type' => 'integer', 'minimum' => 1],
				'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500],
				'requestKey' => ['type' => 'string', 'minLength' => 16, 'maxLength' => 64, 'pattern' => '^[A-Za-z0-9._:-]+$'],
			], ['linkId', 'reason', 'requestKey'],
		);
		return new ToolDefinition($definition->name, $definition->module, $definition->operation,
			$definition->description, $definition->inputSchema, app: 'budgetcheck', grantAllOf: ['budgetcheck' => ['read'], 'files' => ['read']]);
	}

	public function preview(array $arguments, ToolContext $context): array
	{
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->detachSnapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array
	{
		$result = $this->writes->execute(
			self::definition(), $arguments, $context->userId,
			$this->links->detachSnapshot(...),
			$this->links->detachApply(...),
			$this->links->authorizeDetach(...),
			$this->links->linkReferences(...),
		);
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
