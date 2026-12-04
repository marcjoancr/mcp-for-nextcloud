<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\SurveyCheck\Presentation\SurveyCheckResult;
use OCA\Mcp\Modules\Check\SurveyCheck\Reading\SurveyCheckReader;

final class ReadAggregatedResults implements Tool {
	public function __construct(private SurveyCheckReader $reader) {}

	public static function definition(): ToolDefinition {
		return ReadAggregatedResultsDefinition::definition();
	}

	public function execute(array $arguments, ToolContext $context): array {
		return SurveyCheckResult::structured($this->reader->readAggregatedResults($arguments, $context->userId));
	}
}
