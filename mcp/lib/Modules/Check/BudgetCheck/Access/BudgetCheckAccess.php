<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class BudgetCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private BudgetCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, BudgetCheckNativeServices::APP, $user)
                && in_array($this->apps->getAppVersion(BudgetCheckNativeServices::APP), [
                    BudgetCheckNativeServices::VERSION,
                    BudgetCheckNativeServices::COMPANION_VERSION,
                ], true)
                && $this->native->access()->canUseApp($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function requireAppAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    /** @return array<string, mixed> */
    public function workspace(int $workspaceId, string $uid): array {
        $this->requireAppAccess($uid);
        try {
            $this->native->access()->forgetPrivacyModeCache($workspaceId);
            $workspace = $this->native->workspaces()->getForUser($workspaceId, $uid);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return $workspace;
    }

    /** @return array<string, mixed> */
    public function managerWorkspace(int $workspaceId, string $uid): array {
        $workspace = $this->workspace($workspaceId, $uid);
        if (($workspace['role'] ?? null) !== 'manager') {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $workspace;
    }
}
