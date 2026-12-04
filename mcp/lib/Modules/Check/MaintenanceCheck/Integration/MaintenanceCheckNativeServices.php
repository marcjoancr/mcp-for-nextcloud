<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Integration;

use Closure;

/** Lazily resolves the supported MaintenanceCheck native services. */
final class MaintenanceCheckNativeServices {
    public const APP = 'maintenancecheck';
    public const VERSION = '1.3.5';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\MaintenanceCheck\\Service\\AccessControlService');
    }

    public function customers(): object {
        return ($this->resolve)('OCA\\MaintenanceCheck\\Db\\CustomerMapper');
    }

    public function workOrders(): object {
        return ($this->resolve)('OCA\\MaintenanceCheck\\Service\\WorkOrderService');
    }

    public function evidence(): object {
        return ($this->resolve)('OCA\\MaintenanceCheck\\Service\\WoEvidenceService');
    }

    public function checklist(): object {
        return ($this->resolve)('OCA\\MaintenanceCheck\\Service\\WoChecklistService');
    }

    public function workOrderAccess(): object {
        return ($this->resolve)('OCA\\MaintenanceCheck\\Service\\WorkOrderAccessPolicy');
    }

    public function workOrderMapper(): object {
        return ($this->resolve)('OCA\\MaintenanceCheck\\Db\\WorkOrderMapper');
    }
}
