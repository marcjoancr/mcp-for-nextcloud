<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\ListDeadlines;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\RecordOwnTime;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\ListWorkPackages;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\ListFinancingPositions;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\ReadProject;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\ReadDossierReadiness;
use OCA\Mcp\Modules\Check\NachweisCheck\Tools\RecordReceipt;

final class NachweisCheckToolCatalog {
	/** @return list<class-string<Tool>> */
	public static function classes(): array {
		return [ReadProject::class, ListWorkPackages::class, ListDeadlines::class, ReadDossierReadiness::class, ListFinancingPositions::class, RecordOwnTime::class, RecordReceipt::class];
	}

	/** @return array<string, array<string, mixed>> */
	public static function definitions(): array {
		$definitions = [];
		foreach (self::classes() as $tool) {
			$definition = $tool::definition();
			if (isset($definitions[$definition->name])) {
				throw new \LogicException('Duplicate NachweisCheck tool: ' . $definition->name);
			}
			$definitions[$definition->name] = $definition->toArray();
		}
		return $definitions;
	}
}
