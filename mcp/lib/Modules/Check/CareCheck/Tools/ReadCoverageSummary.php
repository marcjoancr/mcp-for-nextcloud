<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CareCheck\Presentation\CareCheckResult;
use OCA\Mcp\Modules\Check\CareCheck\Reading\CareCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadCoverageSummary implements Tool {
	public function __construct(private CareCheckReader $reader) {}

	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'carecheck',
			'carecheck_read_coverage_summary',
			'read',
			'Read aggregate counts for tours, stops, and visits pending review on a date you may dispatch. No care details are returned.',
			[
				'date' => [
					'type' => 'string',
					'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
				],
			],
			['date'],
		);
	}

	public function execute(array $arguments, ToolContext $context): array {
		return CareCheckResult::structured($this->reader->readCoverageSummary($arguments['date'], $context->userId));
	}
}
