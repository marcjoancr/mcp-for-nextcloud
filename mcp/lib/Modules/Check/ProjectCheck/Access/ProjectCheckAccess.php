<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckErrors;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\App\IAppManager;
use OCP\IUserManager;
use OCP\IUserSession;

/** Checks ProjectCheck availability and applies its native resource permissions. */
final class ProjectCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private ProjectCheckNativeServices $native,
        private ?IUserSession $session = null,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, ProjectCheckNativeServices::APP, $user)
                && in_array($this->apps->getAppVersion(ProjectCheckNativeServices::APP), ProjectCheckNativeServices::QUALIFIED_VERSIONS, true)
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

    public function project(string $uid, int $projectId): object {
        $this->assertAppAccess($uid);
        if ($projectId < 1 || !$this->native->projects()->canUserAccessProject($uid, $projectId)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        return ProjectCheckErrors::run(function () use ($projectId): object {
            $project = $this->native->projects()->getProject($projectId);
            if ($project === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            return $project;
        });
    }

    public function addTimeEntryProject(string $uid, int $projectId): object {
        $this->assertAppAccess($uid);
        if ($projectId < 1 || !$this->native->projects()->canUserAddTimeEntryForProject($uid, $projectId)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $this->project($uid, $projectId);
    }

    public function requireProjectCreator(string $uid, int $customerId): object {
        $this->requireProjectCreatorRole($uid);
        if ($customerId < 1 || !$this->native->customers()->canUserViewCustomer($uid, $customerId)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $customer = $this->native->customers()->getCustomer($customerId);
        if ($customer === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $customer;
    }

    /** Require the native global permission and authenticated session used by ProjectCheck project creation. */
    public function requireProjectCreatorRole(string $uid): void {
        $this->assertAppAccess($uid);
        $sessionUser = $this->session?->getUser();
        if ($sessionUser === null || $sessionUser->getUID() !== $uid || !$this->native->projects()->canUserCreateProject($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function requireInternalProjectCreator(string $uid): void {
        $this->assertAppAccess($uid);
        if (!$this->native->supportsProjectDetails()
            || $this->session?->getUser()?->getUID() !== $uid
            || !$this->native->projects()->canUserCreateProject($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function requireCustomerCreator(string $uid): void {
        $this->assertAppAccess($uid);
        $sessionUser = $this->session?->getUser();
        if ($sessionUser === null || $sessionUser->getUID() !== $uid || !$this->native->projects()->canUserCreateCustomer($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function requireProjectEditor(string $uid, int $projectId): object {
        $project = $this->project($uid, $projectId);
        $sessionUser = $this->session?->getUser();
        if ($sessionUser === null || $sessionUser->getUID() !== $uid || !$this->native->projects()->canUserEditProject($uid, $projectId)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $project;
    }

    public function requireCommercialPriceEditor(string $uid, int $projectId): object {
        $project = $this->requireProjectEditor($uid, $projectId);
        if (!$this->native->supportsProjectDetails()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $project;
    }

    /** Require an existing customer that the actor may read before changing a project link. */
    public function requireVisibleCustomer(string $uid, int $customerId): object {
        $this->assertAppAccess($uid);
        if ($customerId < 1 || !$this->native->customers()->canUserViewCustomer($uid, $customerId)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ProjectCheckErrors::run(function () use ($customerId): object {
            $customer = $this->native->customers()->getCustomer($customerId);
            if ($customer === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            return $customer;
        });
    }

    /** @return array{targets: list<string>, restriction: ?string} */
    public function statusTransition(string $uid, object $project): array {
        $service = $this->native->projects();
        $targets = $service->getAllowedStatusTargets((string)$project->getStatus());
        if ($targets === []) {
            return ['targets' => [], 'restriction' => 'no_native_transition'];
        }
        if (!$this->canChangeStatus($uid, (int)$project->getId())) {
            return ['targets' => [], 'restriction' => 'native_permission_required'];
        }
        return ['targets' => $targets, 'restriction' => null];
    }

    private function canChangeStatus(string $uid, int $projectId): bool {
        return $this->session?->getUser()?->getUID() === $uid
            && $this->native->projects()->canUserChangeProjectStatus($uid, $projectId);
    }

    public function requireStatusChanger(string $uid, int $projectId): object {
        $project = $this->project($uid, $projectId);
        if (!$this->canChangeStatus($uid, $projectId)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $project;
    }

    /** Rechecks the stable creator/admin authority after a status write, including final states. */
    public function requireStatusReceiptAuthorizer(string $uid, int $projectId): object {
        $project = $this->project($uid, $projectId);
        $sessionUser = $this->session?->getUser();
        if ($sessionUser === null || $sessionUser->getUID() !== $uid || !$this->native->projects()->canUserDeleteProject($uid, $projectId)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $project;
    }
}
