<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Reading;

use DateTimeImmutable;
use OCA\Mcp\Modules\Check\DutyCheck\Access\DutyCheckAccess;
use OCA\Mcp\Modules\Check\DutyCheck\Integration\DutyCheckNativeServices;

final class DutyCheckReader {
    private const MAX_RANGE_DAYS = 90;

    public function __construct(
        private DutyCheckAccess $access,
        private DutyCheckNativeServices $native,
    ) {}

    public function listOwnShifts(array $arguments, string $uid): array {
        $this->access->assertReadAccess($uid);
        [$from, $to] = $this->range($arguments);
        $rows = $this->native->roster()->myRoster($uid, $from, $to, false);
        $rows = array_values(array_filter(
            $rows,
            static fn (array $shift): bool => isset($shift['dutyDate'])
                && $shift['dutyDate'] >= $from
                && $shift['dutyDate'] <= $to,
        ));

        return [
            'from' => $from,
            'to' => $to,
            'items' => array_map(self::shift(...), $rows),
        ];
    }

    /** @return array{string, string} */
    private function range(array $arguments): array {
        $from = $this->date($arguments['from'] ?? null, 'from');
        $to = $this->date($arguments['to'] ?? null, 'to');
        if ($to < $from) {
            throw new \InvalidArgumentException('The DutyCheck date range must end on or after it starts.');
        }

        $days = (int)$from->diff($to)->format('%a') + 1;
        if ($days > self::MAX_RANGE_DAYS) {
            throw new \InvalidArgumentException('The DutyCheck date range cannot exceed 90 days.');
        }

        return [$from->format('Y-m-d'), $to->format('Y-m-d')];
    }

    private function date(mixed $value, string $field): DateTimeImmutable {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new \InvalidArgumentException('The DutyCheck ' . $field . ' date must use YYYY-MM-DD.');
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = DateTimeImmutable::getLastErrors();
        if ($date === false || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            throw new \InvalidArgumentException('The DutyCheck ' . $field . ' date is invalid.');
        }

        return $date;
    }

    /** @return array{id: int, periodStatus: string, dutyDate: string, startTime: string, endTime: string, breakMinutes: int, locationName: string} */
    private static function shift(array $shift): array {
        return [
            'id' => (int)($shift['id'] ?? 0),
            'periodStatus' => (string)($shift['periodStatus'] ?? ''),
            'dutyDate' => (string)($shift['dutyDate'] ?? ''),
            'startTime' => (string)($shift['startTime'] ?? ''),
            'endTime' => (string)($shift['endTime'] ?? ''),
            'breakMinutes' => (int)($shift['breakMinutes'] ?? 0),
            'locationName' => (string)($shift['locationName'] ?? ''),
        ];
    }
}
