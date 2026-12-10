<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Db;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\IDBConnection;

/** Private actor/contract -> one immutable backend calendar binding. */
final class RenewalTaskBindingStore {
    public function __construct(private IDBConnection $db) {}

    public function get(string $uid, int $contractId): ?array {
        $query = $this->db->getQueryBuilder();
        $query->select('calendar_id')
            ->from('mcp_cc_renewal_tasks')
            ->where($query->expr()->eq('actor_key', $query->createNamedParameter(self::actorKey($uid))))
            ->andWhere($query->expr()->eq('contract_id', $query->createNamedParameter($contractId)))
            ->setMaxResults(1);
        $result = $query->executeQuery();
        try {
            $row = $result->fetch();
        } finally {
            $result->closeCursor();
        }
        return $row === false ? null : ['calendarId' => (int)$row['calendar_id']];
    }

    /** Must be called inside OperationJournal::atomicLocal() before the first DAV effect. */
    public function bind(string $uid, int $contractId, int $calendarId): void {
        $existing = $this->get($uid, $contractId);
        if ($existing !== null) {
            if ($existing['calendarId'] !== $calendarId) {
                throw new ToolFailure('This contract renewal task is bound to another calendar. Use an explicit move operation.');
            }
            return;
        }
        $query = $this->db->getQueryBuilder();
        $query->insert('mcp_cc_renewal_tasks')
            ->setValue('actor_key', $query->createNamedParameter(self::actorKey($uid)))
            ->setValue('contract_id', $query->createNamedParameter($contractId))
            ->setValue('calendar_id', $query->createNamedParameter($calendarId))
            ->setValue('created_at', $query->createNamedParameter(time()))
            ->executeStatement();
    }

    private static function actorKey(string $uid): string {
        return hash('sha256', $uid);
    }
}
