<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Integration;

use Closure;

/** Lazily resolves only the native WorkTimeCheck services used by this read module. */
final class WorkTimeCheckNativeServices {
    public const APP = 'arbeitszeitcheck';
    public const VERSION = '1.13.1';

    /** @param Closure(string):object $resolve
     *  @param null|Closure():object $newTimeEntry test seam; native entities must be newly instantiated per write
     */
    public function __construct(private Closure $resolve, private ?Closure $newTimeEntry = null) {}

    public function permissionService(): object {
        return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\PermissionService');
    }

    public function ownAbsencesBetween(string $uid, string $from, string $to): array {
        $service = ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\AbsenceService');
        return $service->getAbsencesByUser($uid, [
            'date_range' => ['start' => new \DateTime($from), 'end' => new \DateTime($to)],
        ]);
    }

    public function timeEntryMapper(): object {
        return ($this->resolve)('OCA\\ArbeitszeitCheck\\Db\\TimeEntryMapper');
    }

    public function captureMethods(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\TimeCaptureMethodService'); }
    public function teamResolver(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\TeamResolverService'); }
    public function timeZone(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\TimeZoneService'); }
    public function timeTracking(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\TimeTrackingService'); }
    public function monthClosure(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\MonthClosureGuard'); }
    public function workLocations(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\UserWorkLocationService'); }
    public function compliance(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\ComplianceService'); }
    public function laborLawProfiles(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Support\\LaborLawProfileFactory'); }
    public function corrections(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Service\\TimeEntryCorrectionService'); }
    public function auditLog(): object { return ($this->resolve)('OCA\\ArbeitszeitCheck\\Db\\AuditLogMapper'); }

    public function newTimeEntry(): object {
        if ($this->newTimeEntry !== null) {
            return ($this->newTimeEntry)();
        }
        $class = 'OCA\\ArbeitszeitCheck\\Db\\TimeEntry';
        if (!class_exists($class)) {
            throw new \RuntimeException('WorkTimeCheck time entry class is unavailable.');
        }
        return new $class();
    }
}
