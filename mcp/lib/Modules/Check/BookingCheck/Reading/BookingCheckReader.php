<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Reading;

use DateTimeInterface;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BookingCheck\Access\BookingCheckAccess;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;

final class BookingCheckReader {
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 50;
    private const MAX_OFFSET = 500;

    public function __construct(
        private BookingCheckAccess $access,
        private BookingCheckNativeServices $native,
    ) {}

    public function listUpcomingEvents(array $arguments, string $uid): array {
        $this->access->assertReadAccess($uid);
        $offeringId = $this->positiveId($arguments['offeringId'] ?? null, 'offeringId');
        $limit = $this->limit($arguments['limit'] ?? self::DEFAULT_LIMIT);
        $offset = $this->offset($arguments['offset'] ?? 0);
        if ($this->native->offerings()->find($offeringId) === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        $rows = $this->native->events()->findUpcoming($offeringId, $offset + $limit + 1);
        $hasMore = count($rows) > $offset + $limit;
        $items = [];
        foreach (array_slice($rows, $offset, $limit) as $event) {
            $startsAt = $event->getStartsAt();
            $endsAt = $event->getEndsAt();
            $eventId = (int)$event->getId();
            $items[] = [
                'id' => $eventId,
                'offeringId' => (int)$event->getOfferingId(),
                'startsAt' => $startsAt instanceof DateTimeInterface ? $startsAt->format(DateTimeInterface::ATOM) : null,
                'endsAt' => $endsAt instanceof DateTimeInterface ? $endsAt->format(DateTimeInterface::ATOM) : null,
                'capacity' => (int)$event->getCapacity(),
                'availableSeats' => max(0, (int)$this->native->reservations()->available('event', $eventId)),
            ];
        }

        return [
            'offeringId' => $offeringId,
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET
                ? $offset + $limit
                : null,
            'hasMore' => $hasMore,
            'items' => $items,
        ];
    }

    private function positiveId(mixed $value, string $field): int {
        if (!is_int($value) || $value < 1) {
            throw new \InvalidArgumentException('The BookingCheck ' . $field . ' must be a positive integer.');
        }
        return $value;
    }

    private function limit(mixed $value): int {
        if (!is_int($value) || $value < 1) {
            throw new \InvalidArgumentException('The BookingCheck event limit must be a positive integer.');
        }
        return min(self::MAX_LIMIT, $value);
    }

    private function offset(mixed $value): int {
        if (!is_int($value) || $value < 0) {
            throw new \InvalidArgumentException('The BookingCheck event offset must be a non-negative integer.');
        }
        return min(self::MAX_OFFSET, $value);
    }
}
