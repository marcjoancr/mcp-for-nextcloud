<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Receipts;

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

final class BudgetCheckReceiptStore {
    private const TABLE = 'mcp_bc_receipt_links';

    public function __construct(private IDBConnection $db, private ITimeFactory $clock) {}

    /** @param list<int> $transactions */
    public function receiptLinks(string $workspaceKey, array $transactions): array {
        if ($transactions === []) {
            return [];
        }
        $query = $this->db->getQueryBuilder();
        $cursor = $query->select('transaction_id', 'transaction_key', 'file_id', 'file_etag', 'linked_at')
            ->from(self::TABLE)
            ->where($query->expr()->eq('workspace_key', $query->createNamedParameter($workspaceKey)))
            ->andWhere($query->expr()->in('transaction_id', $query->createNamedParameter($transactions, IQueryBuilder::PARAM_INT_ARRAY)))
            ->orderBy('file_id', 'ASC')
            ->executeQuery();
        try {
            return $cursor->fetchAll();
        } finally {
            $cursor->closeCursor();
        }
    }

    public function add(string $workspaceKey, int $transactionId, string $transactionKey, int $fileId, string $etag, string $uid): void {
        $query = $this->db->getQueryBuilder();
        $query->insert(self::TABLE)
            ->setValue('workspace_key', $query->createNamedParameter($workspaceKey))
            ->setValue('transaction_id', $query->createNamedParameter($transactionId, IQueryBuilder::PARAM_INT))
            ->setValue('transaction_key', $query->createNamedParameter($transactionKey))
            ->setValue('file_id', $query->createNamedParameter($fileId, IQueryBuilder::PARAM_INT))
            ->setValue('file_etag', $query->createNamedParameter($etag))
            ->setValue('linked_by', $query->createNamedParameter($uid))
            ->setValue('linked_at', $query->createNamedParameter($this->clock->getTime(), IQueryBuilder::PARAM_INT))
            ->executeStatement();
    }
}
