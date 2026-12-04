<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\SnackCheck\Integration\SnackCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class SnackCheckAccess {
	public function __construct(
		private IAppManager $apps,
		private IUserManager $users,
		private SnackCheckNativeServices $native,
	) {}

	public function permits(string $uid): bool {
		try {
			$user = $uid !== '' ? $this->users->get($uid) : null;
			return $user !== null
				&& $user->getUID() === $uid
				&& $user->isEnabled()
				&& AppEnablement::forUser($this->apps, SnackCheckNativeServices::APP, $user)
				&& $this->apps->getAppVersion(SnackCheckNativeServices::APP) === SnackCheckNativeServices::VERSION
				&& $this->native->access()->canAccessApp($uid);
		} catch (\Throwable) {
			return false;
		}
	}

	public function assertAppAccess(string $uid): void {
		if (!$this->permits($uid)) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
	}

	public function defaultSite(string $uid): object {
		$this->assertAppAccess($uid);
		$site = $this->native->sites()->findByCode('DEFAULT');
		if ($site === null || (int)$site->getActive() !== 1) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		return $site;
	}
}
