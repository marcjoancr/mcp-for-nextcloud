<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class CustomerCheckAccess {
    private const SUPPORTED_VERSIONS = [CustomerCheckNativeServices::VERSION, '1.7.0'];

    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private CustomerCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, CustomerCheckNativeServices::APP, $user)
                && in_array($this->apps->getAppVersion(CustomerCheckNativeServices::APP), self::SUPPORTED_VERSIONS, true)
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

    /** @return array{id:int,name:string} */
    public function workspace(string $uid, int $workspaceId, string $capability): array {
        $this->assertAppAccess($uid);
        if ($workspaceId < 1) {
            throw new \InvalidArgumentException('A positive CustomerCheck workspace ID is required.');
        }

        return CustomerCheckErrors::run(function () use ($uid, $workspaceId, $capability): array {
            $workspaces = $this->native->workspaces();
            // Resolving an MCP tool must not change the workspace selected in the web UI.
            $workspaces->assertCapability($uid, $workspaceId, $capability, false);
            $workspace = $workspaces->requireWorkspace($workspaceId);
            return ['id' => (int)$workspace->getId(), 'name' => (string)$workspace->getName()];
        });
    }

    public function company(int $workspaceId, int $id): object {
        $company = $this->native->companies()->get($id);
        if ((int)$company->getWorkspaceId() !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $company;
    }

    public function verifyReceipt(string $uid, int $workspaceId, ?int $companyId): void {
        $this->workspace($uid, $workspaceId, 'write');
        if ($companyId !== null) {
            CustomerCheckErrors::run(fn (): object => $this->company($workspaceId, $companyId));
        }
    }
}
