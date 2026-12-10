<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class ContractCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private ContractCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, ContractCheckNativeServices::APP, $user)
                && in_array($this->apps->getAppVersion(ContractCheckNativeServices::APP), ContractCheckNativeServices::QUALIFIED_VERSIONS, true)
                && $this->native->access()->hasAppAccess($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function requireAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function requireManager(string $uid): void {
        $this->requireAccess($uid);
        if (!$this->native->access()->canEdit($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }
}
