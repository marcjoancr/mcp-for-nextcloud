<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Access;

use OCA\Mcp\Access\Logs\LogsAccess;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\HealthCheck\Integration\HealthCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserManager;

final class HealthCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private LogsAccess $logs,
        private HealthCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $this->assertEntitled($uid);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertEntitled(string $uid): void {
        $user = $uid !== '' ? $this->users->get($uid) : null;
        if ($user === null || !$user->isEnabled()
            || !$this->apps->isEnabledForUser(HealthCheckNativeServices::APP, $user)
            || $this->apps->getAppVersion(HealthCheckNativeServices::APP) !== HealthCheckNativeServices::VERSION) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if (!$this->logs->permits($uid) || !$this->native->access()->isEntitled($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }
}
