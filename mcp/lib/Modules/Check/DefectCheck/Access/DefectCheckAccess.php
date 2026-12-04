<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\DefectCheck\Integration\DefectCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;
use OCP\IUserSession;

final class DefectCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private IUserSession $session,
        private DefectCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $uid !== '' ? $this->users->get($uid) : null;
            return $user !== null && $user->isEnabled() && $this->session->getUser()?->getUID() === $uid
                && AppEnablement::forUser($this->apps, DefectCheckNativeServices::APP, $user)
                && $this->apps->getAppVersion(DefectCheckNativeServices::APP) === DefectCheckNativeServices::VERSION
                && $this->native->access()->isAppAdmin($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertAdmin(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }
}
