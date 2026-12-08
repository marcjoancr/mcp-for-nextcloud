<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Integration;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** Locks the owned native time entry across confirmation and the service's guarded update. */
final class ProjectCheckTimeEntryLock {
    public function __construct(private IDBConnection $db) {}

    public function acquire(int $id, string $uid): void {
        $query = $this->db->getQueryBuilder();
        // A no-op UPDATE is a locking read on the database versions supported by Nextcloud.
        // MySQL reports no changed rows for this statement, so authorization reads the entry after locking.
        $query->update('pc_time_entries')->set('updated_at', $query->createFunction('updated_at'))
            ->where($query->expr()->eq('id', $query->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
            ->andWhere($query->expr()->eq('user_id', $query->createNamedParameter($uid)))
            ->executeStatement();
    }
}
