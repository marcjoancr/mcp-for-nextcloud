<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadAggregatedResultsDefinition {
	public static function definition(): ToolDefinition {
		return CheckToolDefinition::build(
			'surveycheck',
			'surveycheck_read_aggregated_results',
			'read',
			'Read privacy-protected aggregate results for an archived SurveyCheck survey you own. Questions with small answer groups are suppressed.',
			['surveyId' => ['type' => 'integer', 'minimum' => 1]],
			['surveyId'],
		);
	}
}
