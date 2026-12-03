<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckErrors;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;

final class NachweisCheckAccess {
	public function __construct(
		private IAppManager $apps,
		private IUserManager $users,
		private NachweisCheckNativeServices $native,
	) {}

	public function permits(string $uid): bool {
		try {
			$user = $this->activeUser($uid);
			NachweisCheckErrors::run(fn () => $this->native->permissions()->requireAppAccess($user));
			return true;
		} catch (\Throwable) {
			return false;
		}
	}

	public function assertAppAccess(string $uid): void {
		$user = $this->activeUser($uid);
		NachweisCheckErrors::run(fn () => $this->native->permissions()->requireAppAccess($user));
	}

	public function assertProjectRead(string $uid, int $projectId): void {
		$this->assertAppAccess($uid);
		NachweisCheckErrors::run(fn () => $this->native->permissions()->requireView($projectId, $uid));
	}

	private function activeUser(string $uid): IUser {
		$user = $uid !== '' ? $this->users->get($uid) : null;
		if ($user === null || !$user->isEnabled()
			|| !AppEnablement::forUser($this->apps, NachweisCheckNativeServices::APP, $user)
			|| $this->apps->getAppVersion(NachweisCheckNativeServices::APP) !== NachweisCheckNativeServices::VERSION) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
		return $user;
	}
}
