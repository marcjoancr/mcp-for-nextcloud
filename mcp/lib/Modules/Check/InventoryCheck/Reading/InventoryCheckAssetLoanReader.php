<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Reading;

use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckErrors;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;

final class InventoryCheckAssetLoanReader
{
	public function __construct(private InventoryCheckAccess $access, private InventoryCheckNativeServices $native) {}

	public function read(int $loanId, string $uid): array
	{
		$this->access->assertAssetAccess($uid);
		return InventoryCheckErrors::run(fn (): array => $this->native->assets()->readLoan($uid, $loanId));
	}
}
