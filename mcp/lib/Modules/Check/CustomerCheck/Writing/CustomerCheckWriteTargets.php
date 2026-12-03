<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Writing;

use Closure;
use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;

final class CustomerCheckWriteTargets {
    public function __construct(
        private CustomerCheckAccess $access,
        private CustomerCheckNativeServices $services,
    ) {}

    /** @return array{array{id:int,name:string}, ?object} */
    public function scope(string $uid, int $workspaceId, ?int $companyId, bool $lock): array {
        $workspace = $this->access->workspace($uid, $workspaceId, 'write');
        if ($companyId === null) {
            if ($lock) {
                if (!$this->services->workspaceMapper()->lockRow($workspaceId)) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                $workspace = $this->access->workspace($uid, $workspaceId, 'write');
            }
            return [$workspace, null];
        }

        $company = $this->access->company($workspaceId, $companyId);
        if ($lock) {
            $this->services->companies()->lockRow($companyId);
            $company = $this->access->company($workspaceId, $companyId);
            $this->access->workspace($uid, $workspaceId, 'write');
        }
        if ($company->isArchived()) {
            throw new ToolFailure(Translator::t('This CustomerCheck company is archived.'));
        }
        return [$workspace, $company];
    }

    /** @param Closure():object $get @param (Closure():bool)|null $lock */
    public function related(int $companyId, Closure $get, ?Closure $lock = null): object {
        $entity = $get();
        $this->assertCompany($entity, $companyId);
        if ($lock !== null) {
            if (!$lock()) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $entity = $get();
            $this->assertCompany($entity, $companyId);
        }
        return $entity;
    }

    private function assertCompany(object $entity, int $companyId): void {
        if ((int)$entity->getCompanyId() !== $companyId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }
}
