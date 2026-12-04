<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Reading;

use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckRecords;

final class WorkTimeCheckReader {
    private const MAX_LIMIT = 100;
    private const MAX_OFFSET = 10000;

    public function __construct(
        private WorkTimeCheckAccess $access,
        private WorkTimeCheckNativeServices $native,
    ) {}

    public function listOwnTimeEntries(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = max(1, min(self::MAX_LIMIT, (int)($arguments['limit'] ?? 20)));
        $offset = max(0, min(self::MAX_OFFSET, (int)($arguments['offset'] ?? 0)));

        $entries = $this->native->timeEntryMapper()->findByUser($uid, $limit + 1, $offset);
        $hasMore = count($entries) > $limit;
        return [
            'items' => array_map(
                WorkTimeCheckRecords::ownTimeEntry(...),
                array_slice($entries, 0, $limit),
            ),
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null,
        ];
    }

    public function listOwnAbsences(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $from = $arguments['from'] ?? null;
        $to = $arguments['to'] ?? null;
        if (!is_string($from) || !is_string($to) || !$this->validDate($from) || !$this->validDate($to)) {
            throw new \InvalidArgumentException('Use valid YYYY-MM-DD values for both absence range dates.');
        }
        $start = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);
        if ($end < $start || $start->diff($end)->days > 90) {
            throw new \InvalidArgumentException('The absence range must be ordered and no longer than 90 days.');
        }
        $limit = max(1, min(self::MAX_LIMIT, (int)($arguments['limit'] ?? 20)));
        $offset = max(0, min(self::MAX_OFFSET, (int)($arguments['offset'] ?? 0)));
        $items = $this->native->ownAbsencesBetween($uid, $from, $to);
        $items = array_values(array_filter($items, static fn (object $absence): bool => $absence->getUserId() === $uid));
        $hasMore = count($items) > $offset + $limit;
        return [
            'items' => array_map(WorkTimeCheckRecords::ownAbsence(...), array_slice($items, $offset, $limit)),
            'from' => $from,
            'to' => $to,
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null,
        ];
    }

    private function validDate(string $date): bool {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
