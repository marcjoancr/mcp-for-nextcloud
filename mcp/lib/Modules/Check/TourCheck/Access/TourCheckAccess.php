<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TourCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckErrors;
use OCA\Mcp\Modules\Check\TourCheck\Integration\TourCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;

final class TourCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private IUserSession $session,
        private TourCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $this->assertAppAccess($uid);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertAppAccess(string $uid): void {
        $user = $uid !== '' ? $this->users->get($uid) : null;
        if (!$user instanceof IUser || !$user->isEnabled() || $user->getUID() !== $uid
            || $this->session->getUser()?->getUID() !== $uid
            || !AppEnablement::forUser($this->apps, TourCheckNativeServices::APP, $user)
            || $this->apps->getAppVersion(TourCheckNativeServices::APP) !== TourCheckNativeServices::VERSION) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }

        $nativeUid = TourCheckErrors::run(fn (): string => $this->native->accessControl()->assertAppAccess());
        if ($nativeUid !== $uid) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }
}
