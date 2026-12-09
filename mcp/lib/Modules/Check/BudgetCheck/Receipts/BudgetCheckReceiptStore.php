<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Receipts;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** Reads the legacy archive and records technical migration checkpoints. */
final class BudgetCheckReceiptStore {
    private const TABLE = 'mcp_bc_receipt_links';

    public function __construct(private IDBConnection $db) {}

    /** @param list<int|string>|null $after */
    public function page(string $workspaceKey, ?array $after): array {
        $query = $this->db->getQueryBuilder();
        $query->select('transaction_id', 'transaction_key', 'file_id', 'file_etag', 'linked_by', 'native_attachment_id')
            ->from(self::TABLE)
            ->where($query->expr()->eq('workspace_key', $query->createNamedParameter($workspaceKey)))
            ->orderBy('transaction_id', 'ASC')
            ->addOrderBy('transaction_key', 'ASC')
            ->addOrderBy('file_id', 'ASC')
            ->setMaxResults(100);
        if ($after !== null) {
            [$transactionId, $transactionKey, $fileId] = $after;
            $transactionParam = $query->createNamedParameter($transactionId, IQueryBuilder::PARAM_INT);
            $keyParam = $query->createNamedParameter($transactionKey);
            $fileParam = $query->createNamedParameter($fileId, IQueryBuilder::PARAM_INT);
            $expr = $query->expr();
            $query->andWhere($expr->orX(
                $expr->gt('transaction_id', $transactionParam),
                $expr->andX($expr->eq('transaction_id', $transactionParam), $expr->gt('transaction_key', $keyParam)),
                $expr->andX($expr->eq('transaction_id', $transactionParam), $expr->eq('transaction_key', $keyParam), $expr->gt('file_id', $fileParam)),
            ));
        }
        $cursor = $query->executeQuery();
        try {
            return $cursor->fetchAll();
        } finally {
            $cursor->closeCursor();
        }
    }

    public function checkpointForUpdate(string $workspaceKey, array $row): ?int {
        $cursor = $this->db->executeQuery(
            'SELECT native_attachment_id FROM *PREFIX*mcp_bc_receipt_links'
            . ' WHERE workspace_key = ? AND transaction_id = ? AND transaction_key = ? AND file_id = ? FOR UPDATE',
            [$workspaceKey, (int)$row['transaction_id'], $row['transaction_key'], (int)$row['file_id']],
        );
        try {
            $current = $cursor->fetch();
            if ($current === false) {
                throw new \LogicException('The legacy receipt disappeared during migration.');
            }
            return $current['native_attachment_id'] === null ? null : (int)$current['native_attachment_id'];
        } finally {
            $cursor->closeCursor();
        }
    }

    public function markMigrated(string $workspaceKey, array $row, int $attachmentId): void {
        $query = $this->db->getQueryBuilder();
        $query->update(self::TABLE)
            ->set('native_attachment_id', $query->createNamedParameter($attachmentId, IQueryBuilder::PARAM_INT));
        $this->restrictRow($query, $workspaceKey, $row);
        if ($query->executeStatement() !== 1) {
            throw new \LogicException('The legacy receipt migration checkpoint could not be saved.');
        }
    }

    private function restrictRow(IQueryBuilder $query, string $workspaceKey, array $row): void {
        $expr = $query->expr();
        $query->where($expr->eq('workspace_key', $query->createNamedParameter($workspaceKey)))
            ->andWhere($expr->eq('transaction_id', $query->createNamedParameter((int)$row['transaction_id'], IQueryBuilder::PARAM_INT)))
            ->andWhere($expr->eq('transaction_key', $query->createNamedParameter($row['transaction_key'])))
            ->andWhere($expr->eq('file_id', $query->createNamedParameter((int)$row['file_id'], IQueryBuilder::PARAM_INT)));
    }
}
