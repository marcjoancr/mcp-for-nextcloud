<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\SnackCheck\Presentation\SnackCheckResult;
use OCA\Mcp\Modules\Check\SnackCheck\Reading\SnackCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListMyConsumptions implements \OCA\Mcp\Mcp\Tools\Tool {
	public function __construct(private SnackCheckReader $reader) {}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'snackcheck',
			'snackcheck_list_my_consumptions',
			'read',
			'List your recent SnackCheck consumption entries for the open or latest closed period. Only entries you logged yourself are included.',
			['limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50]],
			[],
		);
	}

	public function execute(array $arguments, \OCA\Mcp\Mcp\Tools\ToolContext $context): array {
		return SnackCheckResult::structured($this->reader->listMyConsumptions($arguments, $context->userId));
	}
}
