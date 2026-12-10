<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\InventoryCheck\Presentation\InventoryCheckResult;
use OCA\Mcp\Modules\Check\InventoryCheck\Reading\InventoryCheckAssetLoanReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadAssetLoan implements Tool
{
	public function __construct(private InventoryCheckAssetLoanReader $reader) {}

	public static function definition(): ToolDefinition
	{
		return CheckToolDefinition::build('inventorycheck', 'inventorycheck_read_asset_loan', 'read',
			'Read one exact serialized-asset loan and its current asset custody. Office access and current asset-location access are required.',
			['loanId' => InventoryCheckToolDefinition::id('Exact asset loan ID.')], ['loanId']);
	}

	public function execute(array $arguments, ToolContext $context): array
	{
		return InventoryCheckResult::structured($this->reader->read((int)$arguments['loanId'], $context->userId));
	}
}
