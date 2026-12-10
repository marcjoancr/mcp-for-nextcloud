<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Integration;

use Closure;

/** Lazily resolves only the qualified TicketCheck 2.7.0 native services. */
final class TicketCheckNativeServices {
    public const APP = 'ticketcheck';
    public const VERSION = '2.7.0';
    public const DEFECT_INTAKE_VERSION = '2.7.0.1';
    public const QUALIFIED_VERSIONS = [self::VERSION, self::DEFECT_INTAKE_VERSION];

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function permissions(): object {
        return ($this->resolve)('OCA\\Ticketcheck\\Service\\PermissionService');
    }

    public function tickets(): object {
        return ($this->resolve)('OCA\\Ticketcheck\\Db\\TicketMapper');
    }

    public function ticketService(): object {
        return ($this->resolve)('OCA\\Ticketcheck\\Service\\TicketService');
    }

    public function userValidation(): object {
        return ($this->resolve)('OCA\\Ticketcheck\\Service\\UserValidationService');
    }

    public function activityEvents(): object {
        return ($this->resolve)('OCA\\Ticketcheck\\Service\\ActivityEventService');
    }

    public function comments(): object {
        return ($this->resolve)('OCA\\Ticketcheck\\Db\\CommentMapper');
    }

    public function helpdeskCustomers(): object {
        return ($this->resolve)('OCA\\Ticketcheck\\Db\\HelpdeskCustomerMapper');
    }
}
