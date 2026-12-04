<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\SurveyCheck\Integration\SurveyCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class SurveyCheckAccess {
	public function __construct(
		private IAppManager $apps,
		private IUserManager $users,
		private SurveyCheckNativeServices $native,
	) {}

	public function permits(string $uid): bool {
		try {
			$user = $uid !== '' ? $this->users->get($uid) : null;
			return $user !== null
				&& $user->getUID() === $uid
				&& $user->isEnabled()
				&& AppEnablement::forUser($this->apps, SurveyCheckNativeServices::APP, $user)
				&& $this->apps->getAppVersion(SurveyCheckNativeServices::APP) === SurveyCheckNativeServices::VERSION
				&& $this->native->roles()->mayEnter($uid);
		} catch (\Throwable) {
			return false;
		}
	}

	public function assertAppAccess(string $uid): void {
		if (!$this->permits($uid)) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
	}

	public function assertAuthorAccess(string $uid): void {
		$this->assertAppAccess($uid);
		if (!$this->native->roles()->canAuthor($uid)) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
	}

	public function ownerSurvey(string $uid, int $surveyId): object {
		$this->assertAppAccess($uid);
		if ($surveyId < 1) {
			throw new \InvalidArgumentException('surveyId must be a positive integer.');
		}
		try {
			return $this->native->surveys()->findForUser($surveyId, $uid, 'owner');
		} catch (\Throwable) {
			// SurveyCheck intentionally collapses missing and non-owner surveys.
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
	}
}
