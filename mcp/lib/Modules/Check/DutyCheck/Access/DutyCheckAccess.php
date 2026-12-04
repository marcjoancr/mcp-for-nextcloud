<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\DutyCheck\Integration\DutyCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

final class DutyCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private IUserSession $session,
        private DutyCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            if ($user === null || !$user->isEnabled() || !$this->isCurrentSessionUser($user, $uid)) {
                return false;
            }
            if (!AppEnablement::forUser($this->apps, DutyCheckNativeServices::APP, $user)
                || $this->apps->getAppVersion(DutyCheckNativeServices::APP) !== DutyCheckNativeServices::VERSION) {
                return false;
            }

            $access = $this->native->accessControl();
            if (!$access->canUseApp($uid)) {
                return false;
            }
            $access->requireEmployee($uid);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertReadAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function assertPlanningAccess(string $uid): void {
        $this->assertReadAccess($uid);
        $this->native->accessControl()->requirePlannerOrAdmin($uid);
    }

    private function isCurrentSessionUser(IUser $user, string $uid): bool {
        $sessionUser = $this->session->getUser();
        return $sessionUser !== null
            && $sessionUser->getUID() === $uid
            && $user->getUID() === $uid;
    }
}
