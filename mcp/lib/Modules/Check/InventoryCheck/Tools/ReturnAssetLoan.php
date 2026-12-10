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

final class ReturnAssetLoan implements WriteTool
{
	public function __construct(private CheckLocalWrite $writes, private InventoryCheckAssetLoans $loans) {}

	public static function definition(): ToolDefinition
	{
		return CheckToolDefinition::build('inventorycheck', 'inventorycheck_return_asset_loan', 'edit',
			'Record return of one exact open serialized-asset loan after confirmation. The saved prior custodian is restored, history is appended, and no stock movement is posted.', [
				'loanId' => InventoryCheckToolDefinition::id('Exact asset loan ID returned by InventoryCheck.'),
				'assetKey' => ['type' => 'string', 'pattern' => '^[a-f0-9]{32}$'],
				'expectedRevision' => ['type' => 'integer', 'minimum' => 1],
			], ['loanId', 'assetKey', 'expectedRevision']);
	}

	public function preview(array $arguments, ToolContext $context): array
	{
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->loans->returnSnapshot(...));
	}

	public function execute(array $arguments, ToolContext $context): array
	{
		$result = $this->writes->execute(self::definition(), $arguments, $context->userId,
			$this->loans->returnSnapshot(...), $this->loans->returnApply(...), $this->loans->authorizeReturn(...), $this->loans->loanReferences(...));
		return ToolResult::json($result) + ['structuredContent' => $result];
	}
}
