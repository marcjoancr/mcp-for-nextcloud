<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\KanzleiCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\KanzleiCheck\Integration\KanzleiCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class KanzleiCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private KanzleiCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->getUID() === $uid
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, KanzleiCheckNativeServices::APP, $user)
                && $this->apps->getAppVersion(KanzleiCheckNativeServices::APP) === KanzleiCheckNativeServices::VERSION
                && $this->native->staffDoor()->isStaff($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertOrganisationAccess(int $id, string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        // Keep ordinary staff within the native “mine” scope.
        if (!$this->native->staffDoor()->isAppAdmin($uid)
            && !in_array($id, $this->native->contacts()->orgsForUser($uid), true)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }
}
