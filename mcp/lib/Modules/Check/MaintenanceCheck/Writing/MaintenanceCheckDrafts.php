<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Writing;

use OCA\Mcp\Modules\Check\MaintenanceCheck\Access\MaintenanceCheckAccess;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckErrors;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Integration\MaintenanceCheckNativeServices;

final class MaintenanceCheckDrafts {
    public function __construct(
        private MaintenanceCheckAccess $access,
        private MaintenanceCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->assertOfficeAccess($uid);
        $title = trim($arguments['title']);
        if ($title === '') {
            throw new \InvalidArgumentException('Use a title for the work order draft.');
        }

        $id = $arguments['customerId'];
        $customer = MaintenanceCheckErrors::run(fn () => $this->native->customers()->findById($id));
        return ['after' => [
            'customerId' => $id,
            'customerName' => $customer->getName(),
            'title' => $title,
            'kind' => 'corrective',
            'status' => 'draft',
        ]];
    }

    public function apply(array $state, string $uid): array {
        $body = $state['after'];
        unset($body['customerName']);
        $order = MaintenanceCheckErrors::run(fn (): array => $this->native->workOrders()->create($uid, $body, true));

        return ['workOrder' => [
            'id' => $order['id'],
            'number' => $order['number'],
            'status' => $order['status'],
            'customerId' => $order['customerId'],
        ]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertOfficeAccess($uid);
        if (isset($privateRefs['maintenancecheck_work_order_id'])) {
            MaintenanceCheckErrors::run(fn () => $this->native->workOrders()->get($privateRefs['maintenancecheck_work_order_id'], $uid));
        }
    }

    public function references(array $result): array {
        $id = $result['workOrder']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('MaintenanceCheck did not return a valid work order ID.');
        }
        return ['maintenancecheck_work_order_id' => $id];
    }
}
