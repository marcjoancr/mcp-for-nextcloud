<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Access;

use OCA\Mcp\Access\AppAvailability\AppEnablement;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;
use OCP\App\IAppManager;
use OCP\IUserManager;

final class InventoryCheckAccess {
    public function __construct(
        private IAppManager $apps,
        private IUserManager $users,
        private InventoryCheckNativeServices $native,
    ) {}

    public function permits(string $uid): bool {
        try {
            $user = $this->users->get($uid);
            return $user !== null
                && $user->isEnabled()
                && AppEnablement::forUser($this->apps, InventoryCheckNativeServices::APP, $user)
                && in_array($this->apps->getAppVersion(InventoryCheckNativeServices::APP), InventoryCheckNativeServices::QUALIFIED_VERSIONS, true)
                && $this->native->accessControl()->canUseApp($uid);
        } catch (\Throwable) {
            return false;
        }
    }

    public function assertAppAccess(string $uid): void {
        if (!$this->permits($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        try {
            $this->native->accessControl()->requireAppUser($uid);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function assertOfficeAccess(string $uid): void {
        $this->assertAppAccess($uid);
        try {
            if (!$this->native->accessControl()->isOffice($uid)) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
        } catch (ToolFailure $failure) {
            throw $failure;
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    /** Office-only serialized asset access; pending native migration stays unavailable. */
    public function assertAssetAccess(string $uid): void {
        $this->assertOfficeAccess($uid);
        try {
            if (!$this->native->assets()->supportsAssets()) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
        } catch (ToolFailure $failure) {
            throw $failure;
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    /** @return array{item: array<string, mixed>, location: array<string, mixed>} */
    public function adjustmentTarget(string $uid, int $itemId, int $locationId): array {
        return $this->movementTarget($uid, $itemId, $locationId, true);
    }

    /** @return array{item: array<string, mixed>, location: array<string, mixed>} */
    public function movementTarget(string $uid, int $itemId, int $locationId, bool $officeRequired): array {
        $this->assertAppAccess($uid);
        try {
            if ($officeRequired && !$this->native->accessControl()->isOffice($uid)) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
            $item = $this->native->items()->get($uid, $itemId);
            $location = $this->native->locations()->get($uid, $locationId);
        } catch (ToolFailure $failure) {
            throw $failure;
        } catch (\Throwable $exception) {
            if (is_a($exception, 'OCA\\InventoryCheck\\Exception\\NotFoundException')
                || is_a($exception, 'OCP\\AppFramework\\Db\\DoesNotExistException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($exception, 'OCA\\InventoryCheck\\Exception\\PermissionDeniedException')
                || is_a($exception, 'OCA\\InventoryCheck\\Exception\\AppAccessDeniedException')) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if (($item['active'] ?? false) !== true || ($location['active'] ?? false) !== true) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['item' => $item, 'location' => $location];
    }
}
