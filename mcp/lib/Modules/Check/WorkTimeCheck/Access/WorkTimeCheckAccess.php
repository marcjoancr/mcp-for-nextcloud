<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class WorkTimeCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private WorkTimeCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        if ($uid === '') {
            return false;
        }
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, WorkTimeCheckNativeServices::APP, $user)
                && $this->apps->getAppVersion(WorkTimeCheckNativeServices::APP) === WorkTimeCheckNativeServices::VERSION
                && $this->native->permissionService()->isUserAllowedByAccessGroups($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertAppAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }
}
