<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\NachweisCheck\Presentation\NachweisCheckResult;
use OCA\Mcp\Modules\Check\NachweisCheck\Reading\NachweisCheckReader;

final class ListWorkPackages implements Tool {
	public function __construct(private NachweisCheckReader $reader) {}

	public static function definition(): ToolDefinition {
		return NachweisCheckToolDefinition::build(
			'nachweischeck_list_work_packages',
			'List a bounded page of work package summary fields in a NachweisCheck project you may view. Use offset to continue.',
			[
				'projectId' => ['type' => 'integer', 'minimum' => 1],
				'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
				'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
			],
			['projectId'],
		);
	}

	public function execute(array $arguments, ToolContext $context): array {
		return NachweisCheckResult::structured($this->reader->listWorkPackages($arguments, $context->userId));
	}
}
