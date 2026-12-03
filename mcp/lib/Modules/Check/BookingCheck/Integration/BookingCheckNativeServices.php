<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Integration;

use Closure;

/** Lazily resolves only the qualified BookingCheck 0.10.5 read services. */
final class BookingCheckNativeServices {
    public const APP = 'bookingcheck';
    public const VERSION = '0.10.5';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function accessControl(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Service\\AccessControlService');
    }

    public function offerings(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Db\\OfferingMapper');
    }

    public function events(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Db\\EventMapper');
    }

    public function reservations(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Service\\ReservationService');
    }
}
