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

final class CustomerCheckCommercialTerms {
    private const FIELDS = [
        'priceStatus' => true, 'amountCents' => true, 'billingCadence' => true,
        'effectiveDateStatus' => true, 'effectiveDate' => true, 'billingResponsibleUid' => true,
        'currencyCode' => true,
    ];

    public function __construct(private CustomerCheckAccess $access, private CustomerCheckNativeServices $native) {}

    public function read(array $args, string $uid): array {
        $this->workspace($args['workspaceId'], $uid, 'read');
        return CustomerCheckErrors::run(function () use ($args): array {
            $this->access->company($args['workspaceId'], $args['companyId']);
            return $this->native->commercialTerms()->readForCompany($args['companyId'], $args['beforeRevision'] ?? null, $args['limit'] ?? 50);
        });
    }

    public function snapshot(array $args, string $uid, bool $lock): array {
        $workspace = $this->workspace($args['workspaceId'], $uid, 'write');
        return CustomerCheckErrors::run(function () use ($args, $uid, $workspace, $lock): array {
            $company = $this->access->company($args['workspaceId'], $args['companyId']);
            if ($lock) {
                $this->native->companies()->lockRow($args['companyId']);
                $this->workspace($args['workspaceId'], $uid, 'write');
                $company = $this->access->company($args['workspaceId'], $args['companyId']);
            }
            $service = $this->native->commercialTerms();
            $existing = $service->readForCompany($args['companyId'], null, 1);
            if ($args['expectedRevision'] !== $existing['revision']) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
            $review = $service->previewForCompany($args['companyId'], array_intersect_key($args, self::FIELDS));
            return [
                'workspace' => $workspace,
                'company' => ['id' => (int)$company->getId(), 'name' => (string)$company->getName()],
                'target' => ['seriesId' => $existing['seriesId'], 'revision' => $existing['revision']],
                'before' => array_intersect_key($existing['current'] ?? [], self::FIELDS),
                'after' => array_intersect_key($review, self::FIELDS),
            ];
        });
    }

    public function append(array $plan, string $uid): array {
        $companyId = (int)$plan['company']['id'];
        $terms = CustomerCheckErrors::run(fn (): array => $this->native->commercialTerms()->appendForCompany($companyId, $plan['workspace']['id'], $uid, [
            'expectedRevision' => $plan['target']['revision'],
        ] + $plan['after']));
        return [
            'companyId' => $companyId, 'seriesId' => $terms['seriesId'],
            'revision' => $terms['revision'], 'current' => $terms['current'],
        ];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        if (($refs['customercheck_company_id'] ?? $args['companyId']) !== $args['companyId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->workspace($args['workspaceId'], $uid, 'write');
        CustomerCheckErrors::run(function () use ($args, $refs): void {
            $this->access->company($args['workspaceId'], $args['companyId']);
            if (isset($refs['customercheck_commercial_terms_id'])) {
                $terms = $this->native->commercialTerms()->readForCompany($args['companyId'], null, 1);
                if ($terms['seriesId'] !== $refs['customercheck_commercial_terms_id']) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        });
    }

    public function references(array $result): array {
        return [
            'customercheck_company_id' => $result['companyId'],
            'customercheck_commercial_terms_id' => $result['seriesId'],
            'customercheck_commercial_terms_revision_id' => $result['current']['id'],
        ];
    }

    private function workspace(int $id, string $uid, string $capability): array {
        $workspace = $this->access->workspace($uid, $id, $capability);
        if (!$this->native->supportsCommercialTerms()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $workspace;
    }
}
