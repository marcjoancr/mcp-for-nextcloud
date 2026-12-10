<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckTransitions;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class ArchiveContract implements WriteTool
{
	public function __construct(private CheckLocalWrite $writes, private ContractCheckTransitions $transitions) {}

	public static function definition(): ToolDefinition
	{
		return ContractCheckDefinitions::build('contractcheck_archive_contract', 'edit', 'Archive a visible draft, terminated, or expired ContractCheck contract through the native lifecycle after confirmation.', [
			'id' => ['type' => 'integer', 'minimum' => 1],
			'revision' => ['type' => 'integer', 'minimum' => 0],
		], ['id', 'revision']);
	}

	public function preview(array $arguments, ToolContext $context): array
	{
		$snapshot = fn (array $a, string $uid, bool $lock): array => $this->transitions->snapshot('archive', $a, $uid, $lock);
		return $this->writes->preview(self::definition(), $arguments, $context->userId, $snapshot);
	}

	public function execute(array $arguments, ToolContext $context): array
	{
		$snapshot = fn (array $a, string $uid, bool $lock): array => $this->transitions->snapshot('archive', $a, $uid, $lock);
		$authorize = function (array $a, string $uid, array $refs): void {
			$this->transitions->authorize('archive', $a, $uid, $refs);
		};
		return ContractCheckResult::structured($this->writes->execute(self::definition(), $arguments, $context->userId,
			$snapshot, $this->transitions->apply(...), $authorize, $this->transitions->references(...)));
	}
}
