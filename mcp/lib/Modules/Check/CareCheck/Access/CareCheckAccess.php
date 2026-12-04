<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CareCheck\Integration\CareCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

final class CareCheckAccess {
	public function __construct(
		private IAppManager $apps,
		private IUserManager $users,
		private IUserSession $session,
		private CareCheckNativeServices $native,
	) {}

	public function permits(string $uid): bool {
		try {
			$this->assertAccess($uid);
			return true;
		} catch (\Throwable) {
			return false;
		}
	}

	public function assertReadAccess(string $uid): string {
		try {
			return $this->assertAccess($uid);
		} catch (\Throwable) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
	}

	private function assertAccess(string $uid): string {
		$user = $uid !== '' ? $this->users->get($uid) : null;
		$sessionUser = $this->session->getUser();
		if ($user === null || !$user->isEnabled() || $sessionUser === null
			|| $user->getUID() !== $uid || $sessionUser->getUID() !== $uid
			|| !AppEnablement::forUser($this->apps, CareCheckNativeServices::APP, $user)
			|| $this->apps->getAppVersion(CareCheckNativeServices::APP) !== CareCheckNativeServices::VERSION) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}

		$acl = $this->native->acl();
		$acl->assertAppAccess();
		$actorRef = $acl->actorRef(null);
		if ($actorRef !== 'uid:' . $uid) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
		$acl->assertDispatch($actorRef);

		return $actorRef;
	}
}
