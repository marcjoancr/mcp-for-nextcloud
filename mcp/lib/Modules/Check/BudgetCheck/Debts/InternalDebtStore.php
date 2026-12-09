<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Debts;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

final class InternalDebtStore {
    private const DEBTS = 'mcp_bc_debts';
    private const SETTLEMENTS = 'mcp_bc_settlements';
    private const REVERSALS = 'mcp_bc_settlement_reversals';

    public function __construct(private IDBConnection $db, ITimeFactory $clock) {}

    /** Read-only export used to migrate legacy MCP-owned rows into BudgetCheck's native domain. */
    public function exportForNativeMigration(int $workspaceId, string $workspaceKey): array {
        foreach ([self::DEBTS, self::SETTLEMENTS, self::REVERSALS] as $table) {
            if (!$this->db->tableExists($table)) {
                return [];
            }
        }
        $qb = $this->db->getQueryBuilder();
        $cursor = $qb->select('*')->from(self::DEBTS)
            ->where($qb->expr()->eq('workspace_id', $qb->createNamedParameter($workspaceId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('workspace_key', $qb->createNamedParameter($workspaceKey)))
            ->orderBy('id', 'ASC')->executeQuery();
        try {
            $rows = $cursor->fetchAll();
        } finally {
            $cursor->closeCursor();
        }
        $legacy = [];
        foreach ($rows as $row) {
            $payments = $this->exportSettlements((int)$row['id']);
            $legacy[] = [
                'workspaceId' => (int)$row['workspace_id'],
                'legacyId' => (int)$row['id'],
                'title' => (string)$row['title'],
                'debtorId' => (string)$row['debtor_uid'],
                'creditorId' => (string)$row['creditor_uid'],
                'currency' => (string)$row['currency_code'],
                'currencyDecimals' => (int)$row['currency_decimals'],
                'amountMinor' => (int)$row['amount_minor'],
                'settledMinor' => (int)$row['settled_minor'],
                'incurredOn' => (string)$row['incurred_on'],
                'createdBy' => (string)$row['created_by'],
                'createdAt' => (int)$row['created_at'],
                'cancelledBy' => $row['cancelled_by'] === null ? null : (string)$row['cancelled_by'],
                'cancelledAt' => $row['cancelled_at'] === null ? null : (int)$row['cancelled_at'],
                'cancelReason' => $row['cancel_reason'] === null ? null : (string)$row['cancel_reason'],
                'settlements' => $payments,
            ];
        }
        return $legacy;
    }

    private function exportSettlements(int $debtId): array {
        $qb = $this->db->getQueryBuilder();
        $cursor = $qb->select('s.id', 's.amount_minor', 's.paid_on', 's.created_by', 's.created_at',
            'r.reason AS reversal_reason', 'r.reversed_by', 'r.reversed_at')->from(self::SETTLEMENTS, 's')
            ->leftJoin('s', self::REVERSALS, 'r', $qb->expr()->eq('r.settlement_id', 's.id'))
            ->where($qb->expr()->eq('s.debt_id', $qb->createNamedParameter($debtId, IQueryBuilder::PARAM_INT)))
            ->orderBy('s.id', 'ASC')->executeQuery();
        try { $rows = $cursor->fetchAll(); } finally { $cursor->closeCursor(); }
        return array_map(static function (array $row): array {
            $item = ['id' => (int)$row['id'], 'amountMinor' => (int)$row['amount_minor'], 'paidOn' => (string)$row['paid_on'],
                'createdBy' => (string)$row['created_by'], 'createdAt' => (int)$row['created_at']];
            if ($row['reversal_reason'] !== null) {
                $item['reversal'] = ['reason' => (string)$row['reversal_reason'], 'reversedBy' => (string)$row['reversed_by'], 'reversedAt' => (int)$row['reversed_at']];
            }
            return $item;
        }, $rows);
    }
}
