<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class MaintenanceCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private MaintenanceCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, MaintenanceCheckNativeServices::APP, $user)
                && $this->apps->getAppVersion(MaintenanceCheckNativeServices::APP) === MaintenanceCheckNativeServices::VERSION
                && $this->native->accessControl()->canUseApp($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertOfficeAccess(string $uid): void {
        $this->assertAppAccess($uid);
        if (!$this->native->accessControl()->isOffice($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function assertAppAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }
}
