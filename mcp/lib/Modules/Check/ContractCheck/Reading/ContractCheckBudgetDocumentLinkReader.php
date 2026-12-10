<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckFiles;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;

final class ContractCheckBudgetDocumentLinkReader
{
	public function __construct(
		private ContractCheckAccess $access,
		private ContractCheckFiles $files,
		private ContractCheckNativeServices $native,
	) {
	}

	public function read(int $linkId, string $uid): array
	{
		if (!$this->native->supportsBudgetDocumentLinks()) { throw new ToolFailure(ToolFailure::FORBIDDEN); }
		$this->access->requireManager($uid);
		$link = $this->native->budgetDocumentLinks()->readLink($linkId, $uid);
		$sourceFileId = $this->native->budgetDocumentLinks()->sourceFileIdForActor($linkId, $uid);
		$this->files->requireVisibleFile($uid, $sourceFileId);
		return $link;
	}
}
