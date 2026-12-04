<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\SnackCheck\Presentation\SnackCheckResult;
use OCA\Mcp\Modules\Check\SnackCheck\Reading\SnackCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListDefaultSiteItems implements Tool {
	public function __construct(private SnackCheckReader $reader) {}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'snackcheck',
			'snackcheck_list_default_site_items',
			'read',
			'List active SnackCheck items at the default site with IDs and prices.',
			[
				'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
				'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => SnackCheckReader::MAX_CATALOG_OFFSET],
			],
			[],
		);
	}

	public function execute(array $arguments, ToolContext $context): array {
		return SnackCheckResult::structured($this->reader->listDefaultSiteItems($arguments, $context->userId));
	}
}
