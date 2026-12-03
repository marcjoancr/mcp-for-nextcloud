<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Integration;

use Closure;

/** Lazily resolves CustomerCheck's native services and mappers. */
final class CustomerCheckNativeServices {
    public const APP = 'customercheck';
    public const VERSION = '1.6.193';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\AccessControlService');
    }

    public function workspaces(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\WorkspaceAccessService');
    }

    public function companies(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\CompanyService');
    }

    public function contacts(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\PersonService');
    }

    public function deals(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\DealService');
    }

    public function activities(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\ActivityService');
    }

    public function agreements(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\AgreementService');
    }

    public function workspaceMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\WorkspaceMapper');
    }

    public function dealMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\DealMapper');
    }

    public function activityMapper(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Db\\ActivityMapper');
    }

    public function siblingWrites(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\SiblingCustomerWriteService');
    }

    public function mailReview(): object {
        return ($this->resolve)('OCA\\CustomerCheck\\Service\\ReviewService');
    }
}
