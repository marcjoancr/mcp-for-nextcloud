<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\CustomerCheck\Integration\CustomerCheckNativeServices;

/** Enforces the ProjectCheck app gate and target ACL for a CustomerCheck company link. */
final class CustomerCheckProjectCustomerLink {

    /** @param Closure(string):bool $projectAccess ProjectCheck native app access, including its pinned version */
    public function __construct(
        private CustomerCheckNativeServices $services,
        private Closure $projectAccess,
    ) {}

    public function assertAvailable(string $uid): void {
        if (!($this->projectAccess)($uid) || !$this->services->siblingWrites()->projectWriteAvailable()) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    public function assertVisible(object $company, string $uid, int $customerId): void {
        $this->visibleCustomer($company, $uid, $customerId);
    }

    /** @return array{id:int,name:string} */
    public function visibleCustomer(object $company, string $uid, int $customerId): array {
        $this->assertAvailable($uid);
        $request = $this->services->projectCustomerWriteRequest([
            'actorUid' => $uid,
            'displayName' => (string)$company->getName(),
            'crmCompanyId' => (int)$company->getId(),
            'crmCompanySlug' => (string)$company->getSlug(),
            'crmUpdatedAt' => $company->getUpdatedAt()?->format('Y-m-d H:i:s'),
            'existingPcCustomerId' => $customerId,
        ]);
        $result = $this->services->projectCustomerWriteFacade()->ensureLink($request);
        $linkedId = (int)($result->data['pcCustomerId'] ?? 0);
        if (!$result->ok || $linkedId !== $customerId || ($result->data['created'] ?? true) !== false) {
            // Treat inaccessible and missing ProjectCheck customers alike to avoid disclosure.
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['id' => $customerId, 'name' => (string)($result->data['displayName'] ?? '')];
    }
}
