<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation;

final class WorkTimeCheckRecords {
    public static function ownTimeEntry(object $entry): array {
        return [
            'id' => (int)$entry->getId(),
            'startTime' => self::dateTime($entry->getStartTime()),
            'endTime' => self::dateTime($entry->getEndTime()),
            'durationHours' => $entry->getDurationHours() !== null ? (float)$entry->getDurationHours() : null,
            'status' => (string)$entry->getStatus(),
            'description' => $entry->getDescription() !== null ? (string)$entry->getDescription() : null,
            'isManualEntry' => (bool)$entry->getIsManualEntry(),
        ];
    }

    private static function dateTime(?\DateTimeInterface $dateTime): ?string {
        return $dateTime?->format(DATE_ATOM);
    }
}
