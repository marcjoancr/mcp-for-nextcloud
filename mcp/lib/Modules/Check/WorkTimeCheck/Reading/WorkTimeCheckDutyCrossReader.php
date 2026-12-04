<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Reading;

use OCA\Mcp\Modules\Check\DutyCheck\Reading\DutyCheckReader;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckRecords;

/** Compares authorized own absence requests with own published DutyCheck shifts. */
final class WorkTimeCheckDutyCrossReader {
    public function __construct(
        private WorkTimeCheckAccess $workTimeAccess,
        private WorkTimeCheckNativeServices $workTime,
        private DutyCheckReader $dutyReader,
    ) {}

    public function compare(array $arguments, string $uid): array {
        $this->workTimeAccess->assertAppAccess($uid);
        $from = $arguments['from'] ?? null;
        $to = $arguments['to'] ?? null;
        if (!is_string($from) || !is_string($to) || !$this->validDate($from) || !$this->validDate($to)) {
            throw new \InvalidArgumentException('Use valid YYYY-MM-DD values for both comparison dates.');
        }
        $start = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);
        if ($end < $start || $start->diff($end)->days > 90) {
            throw new \InvalidArgumentException('The comparison range must be ordered and no longer than 90 days.');
        }
        // DutyCheckReader enforces that this UID is the current session actor and has native employee access.
        $shifts = $this->dutyReader->listOwnShifts(['from' => $from, 'to' => $to], $uid)['items'];
        $absences = $this->workTime->ownAbsencesBetween($uid, $from, $to);
        $absences = array_values(array_filter($absences, static fn (object $absence): bool => $absence->getUserId() === $uid));
        $records = array_map(WorkTimeCheckRecords::ownAbsence(...), $absences);
        $approved = array_values(array_filter($records, self::blocksShift(...)));
        $conflicts = [];
        foreach ($shifts as $shift) {
            foreach ($approved as $absence) {
                if ($shift['dutyDate'] >= $absence['startDate'] && $shift['dutyDate'] <= $absence['endDate']) {
                    $conflicts[] = ['shiftId' => $shift['id'], 'absenceId' => $absence['id'],
                        'date' => $shift['dutyDate'], 'status' => 'approved_absence_overlaps_shift'];
                }
            }
        }
        return ['from' => $from, 'to' => $to, 'shifts' => $shifts, 'absences' => $records, 'conflicts' => $conflicts];
    }

    private function validDate(string $date): bool {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        $errors = \DateTimeImmutable::getLastErrors();
        return preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date) === 1 && $parsed !== false
            && $parsed->format('Y-m-d') === $date
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }

    /** Mirrors DutyCheck's qualified ArbeitszeitCheckTypeMapper blocking rules. */
    private static function blocksShift(array $absence): bool {
        if ($absence['status'] !== 'approved') {
            return false;
        }
        if (in_array($absence['type'], ['home_office', 'business_trip'], true)) {
            return false;
        }
        return in_array($absence['type'], [
            'vacation', 'sick_leave', 'unpaid_leave', 'personal_leave', 'parental_leave', 'special_leave',
            'child_sick', 'overtime_comp',
        ], true) || str_starts_with($absence['type'], 'custom_');
    }
}
