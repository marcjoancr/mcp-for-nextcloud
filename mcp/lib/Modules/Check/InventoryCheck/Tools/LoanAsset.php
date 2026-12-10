<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\InventoryCheck\Writing\InventoryCheckAssetLoans;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class LoanAsset implements WriteTool
{
	public function __construct(private CheckLocalWrite $writes, private InventoryCheckAssetLoans $loans) {}

	public static function definition(): ToolDefinition
	{
		return CheckToolDefinition::build('inventorycheck', 'inventorycheck_loan_asset', 'edit',
			'Loan one serialized asset to a person or company after confirmation. Ownership remains unchanged; custody is updated, the prior custodian is retained for return, and no stock movement is posted.', [
				'assetKey' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'],
				'expectedRevision' => ['type' => 'integer', 'minimum' => 1],
				'borrower' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
					'kind' => ['type' => 'string', 'enum' => ['person', 'company']],
					'personId' => InventoryCheckToolDefinition::id('Existing InventoryCheck person ID.'),
					'companyName' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
				], 'required' => ['kind']],
				'dueOn' => ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
			], ['assetKey', 'expectedRevision', 'borrower']);
	}

	public function preview(array $arguments, ToolContext $context): array
	{
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->loans->loanSnapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array
	{
		$result = $this->writes->execute(self::definition(), $arguments, $context->userId,
			$this->loans->loanSnapshot(...), $this->loans->loanApply(...), $this->loans->authorizeLoan(...), $this->loans->loanReferences(...));
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
