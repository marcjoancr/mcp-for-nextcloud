<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Reading;

use OCA\Mcp\Modules\Check\HomeCheck\Access\HomeCheckAccess;
use OCA\Mcp\Modules\Check\HomeCheck\Integration\HomeCheckNativeServices;

final class HomeCheckReader {
	public function __construct(
		private HomeCheckAccess $access,
		private HomeCheckNativeServices $native,
	) {}

	public function readOwnLayoutSummary(string $uid): array {
		$this->access->assertReadAccess($uid);
		$summary = $this->native->layout()->summarizeForUser($uid);

		return [
			'appCount' => (int)$summary['appCount'],
			'folderCount' => (int)$summary['folderCount'],
			'tileCount' => (int)$summary['tileCount'],
			'isDefaultLanding' => (bool)$summary['isDefaultLanding'],
			'hasPersonalLayout' => (bool)$summary['hasPersonalLayout'],
		];
	}
}
