<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckBudgetDocumentLinkReader;

final class ReadBudgetDocumentLink implements Tool
{
	public function __construct(private ContractCheckBudgetDocumentLinkReader $reader) {}

	public static function definition(): ToolDefinition
	{
		$definition = ContractCheckDefinitions::build(
			'contractcheck_read_budget_document_link', 'read',
			'Read one exact ContractCheck to BudgetCheck economic-document relationship. Both native manager scopes must still allow access.',
			['linkId' => ['type' => 'integer', 'minimum' => 1]], ['linkId'],
		);
		return new ToolDefinition($definition->name, $definition->module, $definition->operation,
			$definition->description, $definition->inputSchema, app: 'budgetcheck', grantAllOf: ['budgetcheck' => ['read'], 'files' => ['read']]);
	}

	public function execute(array $arguments, ToolContext $context): array
	{
		return ContractCheckResult::structured($this->reader->read((int)$arguments['linkId'], $context->userId));
	}
}
