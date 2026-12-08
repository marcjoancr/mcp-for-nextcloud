<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Writing;

use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckErrors;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;

final class ProjectCheckCustomers {
    public function __construct(private ProjectCheckAccess $access, private ProjectCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireCustomerCreator($uid);
        $name = trim((string)$arguments['name']);
        if ($name === '') { throw new \InvalidArgumentException('Customer name is required.'); }
        $after = ['name' => $name];
        foreach (['email', 'phone', 'address', 'contactPerson'] as $field) {
            if (isset($arguments[$field]) && trim((string)$arguments[$field]) !== '') {
                $after[match ($field) { 'contactPerson' => 'contact_person', default => $field }] = trim((string)$arguments[$field]);
            }
        }
        return ['target' => ['scope' => 'new-customer'], 'after' => $after];
    }

    public function create(array $state, string $uid): array {
        $customer = ProjectCheckErrors::run(fn () => $this->native->customers()->createCustomer($state['after'], $uid));
        return ['customer' => ['id' => (int)$customer->getId(), 'name' => (string)$customer->getName()]];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $this->access->requireCustomerCreator($uid);
        if (isset($refs['projectcheck_customer_id'])) {
            $id = $refs['projectcheck_customer_id'];
            if (!$this->native->customers()->canUserViewCustomer($uid, $id)) {
                throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        $id = $result['customer']['id'] ?? null;
        if (!is_int($id) || $id < 1) { throw new \LogicException('ProjectCheck returned an invalid customer identity.'); }
        return ['projectcheck_customer_id' => $id];
    }
}
