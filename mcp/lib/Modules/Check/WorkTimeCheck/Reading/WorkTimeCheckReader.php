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
}
