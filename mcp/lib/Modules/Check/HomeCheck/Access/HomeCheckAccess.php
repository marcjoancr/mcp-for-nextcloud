<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\HomeCheck\Integration\HomeCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

final class HomeCheckAccess {
	public function __construct(
		private IAppManager $apps,
		private IUserManager $users,
		private IUserSession $session,
	) {}

	public function permits(string $uid): bool {
		try {
			return $this->activeUser($uid) !== null;
		} catch (\Throwable) {
			return false;
		}
	}

	public function assertReadAccess(string $uid): void {
		if (!$this->permits($uid)) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
	}

	private function activeUser(string $uid): ?IUser {
		$user = $uid !== '' ? $this->users->get($uid) : null;
		// LayoutService reads navigation entries from the current Nextcloud session.
		if ($user === null || $user->getUID() !== $uid || !$user->isEnabled()
			|| $this->session->getUser()?->getUID() !== $uid
			|| !AppEnablement::forUser($this->apps, HomeCheckNativeServices::APP, $user)
			|| $this->apps->getAppVersion(HomeCheckNativeServices::APP) !== HomeCheckNativeServices::VERSION) {
			return null;
		}

		return $user;
	}
}
