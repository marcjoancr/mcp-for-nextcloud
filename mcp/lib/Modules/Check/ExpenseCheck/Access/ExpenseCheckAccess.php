<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class ExpenseCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private ExpenseCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->getUID() === $uid
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, ExpenseCheckNativeServices::APP, $user)
                && in_array($this->apps->getAppVersion(ExpenseCheckNativeServices::APP), ExpenseCheckNativeServices::QUALIFIED_VERSIONS, true)
                && $this->native->accessControl()->canUseApp($uid);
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
