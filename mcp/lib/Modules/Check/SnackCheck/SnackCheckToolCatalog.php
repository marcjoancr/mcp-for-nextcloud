<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\SnackCheck\Tools\RecordOwnConsumption;
use OCA\Mcp\Modules\Check\SnackCheck\Tools\ListDefaultSiteItems;
use OCA\Mcp\Modules\Check\SnackCheck\Tools\ListMyConsumptions;

final class SnackCheckToolCatalog {
	/** @return list<class-string<Tool>> */
	public static function classes(): array {
		return [ListMyConsumptions::class, ListDefaultSiteItems::class, RecordOwnConsumption::class];
	}

	/** @return array<string, array<string, mixed>> */
	public static function definitions(): array {
		$definitions = [];
		foreach (self::classes() as $tool) {
			$definition = $tool::definition();
			if (isset($definitions[$definition->name])) {
				throw new \LogicException('Duplicate tool: ' . $definition->name);
			}
			$definitions[$definition->name] = $definition->toArray();
		}
		return $definitions;
	}
}
