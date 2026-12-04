<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\SurveyCheck\Tools\ReadAggregatedResults;
use OCA\Mcp\Modules\Check\SurveyCheck\Tools\CreateSurveyDraft;

final class SurveyCheckToolCatalog {
	/** @return list<class-string<Tool>> */
	public static function classes(): array {
		return [ReadAggregatedResults::class, CreateSurveyDraft::class];
	}

	public static function definitions(): array {
		$definitions = [];
		foreach (self::classes() as $tool) {
			$definition = $tool::definition()->toArray();
			$name = $definition['name'];
			if (isset($definitions[$name])) {
				throw new \LogicException('Duplicate SurveyCheck tool definition.');
			}
			$definitions[$name] = $definition;
		}
		return $definitions;
	}
}
