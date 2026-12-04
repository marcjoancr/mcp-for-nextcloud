<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

final class BookingCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private IUserSession $session,
        private BookingCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            if ($user === null || !$user->isEnabled() || !$this->isCurrentSessionUser($user, $uid)) {
                return false;
            }
            if (!AppEnablement::forUser($this->apps, BookingCheckNativeServices::APP, $user)
                || $this->apps->getAppVersion(BookingCheckNativeServices::APP) !== BookingCheckNativeServices::VERSION) {
                return false;
            }

            return $this->native->accessControl()->canUseApp($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertReadAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function assertWaitlistAccess(string $uid): void {
        $this->assertReadAccess($uid);
        if (!$this->native->accessControl()->canManageAppConfiguration($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    private function isCurrentSessionUser(IUser $user, string $uid): bool {
        $sessionUser = $this->session->getUser();
        return $sessionUser !== null
            && $sessionUser->getUID() === $uid
            && $user->getUID() === $uid;
    }
}
