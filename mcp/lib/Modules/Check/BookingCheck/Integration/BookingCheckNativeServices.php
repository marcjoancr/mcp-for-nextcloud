<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Integration;

use Closure;

/** Lazily resolves only the qualified BookingCheck 0.10.5 services. */
final class BookingCheckNativeServices {
    public const APP = 'bookingcheck';
    public const VERSION = '0.10.5';

    /**
     * @param Closure(string):object $resolve
     * @param Closure(array):object|null $buildOffering
     */
    public function __construct(private Closure $resolve, private ?Closure $buildOffering = null) {}

    public function newOffering(array $fields): object {
        if ($this->buildOffering !== null) {
            return ($this->buildOffering)($fields);
        }
        $class = 'OCA\\BookingCheck\\Db\\Offering';
        if (!class_exists($class)) {
            throw new \LogicException('The BookingCheck offering entity is unavailable.');
        }
        return $class::fromParams($fields);
    }

    public function audit(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Service\\AuditService');
    }

    public function accessControl(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Service\\AccessControlService');
    }

    public function offerings(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Db\\OfferingMapper');
    }

    public function events(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Db\\EventMapper');
    }

    public function license(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Service\\LicenseService');
    }

    public function waitlist(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Service\\WaitlistService');
    }

    public function waitlistEntries(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Db\\WaitlistEntryMapper');
    }

    public function reservations(): object {
        return ($this->resolve)('OCA\\BookingCheck\\Service\\ReservationService');
    }
}
