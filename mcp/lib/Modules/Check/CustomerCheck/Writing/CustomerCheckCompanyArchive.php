<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Access\CustomerCheckAccess;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckErrors;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;

final class CustomerCheckCompanyArchive {
    public function __construct(private CustomerCheckAccess $access, private CustomerCheckNativeServices $native) {}

    public function snapshot(array $args, string $uid, bool $lock): array {
        $workspace = $this->access->workspace($uid, $args['workspaceId'], 'delete');
        return CustomerCheckErrors::run(function () use ($args, $uid, $workspace, $lock): array {
            $company = $this->access->company($args['workspaceId'], $args['companyId']);
            if ($lock) {
                $this->native->companies()->lockRow($args['companyId']);
                $this->access->workspace($uid, $args['workspaceId'], 'delete');
                $company = $this->access->company($args['workspaceId'], $args['companyId']);
            }
            return [
                'workspace' => $workspace,
                'company' => ['id' => (int)$company->getId(), 'name' => (string)$company->getName()],
                'target' => ['revision' => $company->getUpdatedAt()?->format(DATE_ATOM)],
                'before' => ['archived' => $company->isArchived()],
                'after' => ['archived' => $args['archived']],
            ];
        });
    }

    public function apply(array $plan, string $uid): array {
        return CustomerCheckErrors::run(function () use ($plan, $uid): array {
            $companies = $this->native->companies();
            $id = $plan['company']['id'];
            $revision = $plan['target']['revision'];
            $company = $plan['after']['archived'] ? $companies->archive($id, $uid, $revision) : $companies->restore($id, $uid, $revision);
            return ['company' => [
                'id' => (int)$company->getId(), 'workspaceId' => (int)$company->getWorkspaceId(),
                'name' => (string)$company->getName(), 'archived' => $company->isArchived(),
                'updatedAt' => $company->getUpdatedAt()?->format(DATE_ATOM),
            ]];
        });
    }

    public function authorize(array $args, string $uid, array $refs): void {
        if (($refs['customercheck_company_id'] ?? $args['companyId']) !== $args['companyId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->workspace($uid, $args['workspaceId'], 'delete');
        CustomerCheckErrors::run(fn () => $this->access->company($args['workspaceId'], $args['companyId']));
    }

    public function references(array $result): array {
        return ['customercheck_company_id' => $result['company']['id']];
    }
}
