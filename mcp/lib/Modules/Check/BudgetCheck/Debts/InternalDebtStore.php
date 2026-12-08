<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Debts;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

final class InternalDebtStore {
    private const DEBTS = 'mcp_bc_debts';
    private const SETTLEMENTS = 'mcp_bc_settlements';
    private const REVERSALS = 'mcp_bc_settlement_reversals';

    public function __construct(private IDBConnection $db, private ITimeFactory $clock) {}

    public function get(int $workspaceId, string $workspaceKey, int $debtId): array {
        $qb = $this->scoped($workspaceId, $workspaceKey);
        $qb->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($debtId, IQueryBuilder::PARAM_INT)));
        $cursor = $qb->executeQuery();
        try {
            $row = $cursor->fetch();
        } finally {
            $cursor->closeCursor();
        }
        if ($row === false) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $this->debt($row);
    }

    public function page(int $workspaceId, string $workspaceKey, ?string $status, int $afterId, int $limit): array {
        $qb = $this->scoped($workspaceId, $workspaceKey);
        $qb->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)));
        if ($status === 'cancelled') {
            $qb->andWhere($qb->expr()->isNotNull('cancelled_at'));
        } elseif ($status !== null) {
            $qb->andWhere($qb->expr()->isNull('cancelled_at'));
            $qb->andWhere($status === 'open'
                ? $qb->expr()->lt('settled_minor', 'amount_minor')
                : $qb->expr()->eq('settled_minor', 'amount_minor'));
        }
        [$rows, $next] = $this->readPage($qb, $limit);
        return [array_map($this->debt(...), $rows), $next];
    }

    public function settlements(int $debtId, int $afterId, int $limit): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('s.id', 's.amount_minor', 's.paid_on', 's.created_by', 's.created_at', 'r.reason AS reversal_reason', 'r.reversed_by', 'r.reversed_at')
            ->from(self::SETTLEMENTS, 's')->leftJoin('s', self::REVERSALS, 'r', $qb->expr()->eq('r.settlement_id', 's.id'))
            ->where($qb->expr()->eq('s.debt_id', $qb->createNamedParameter($debtId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->gt('s.id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)));
        [$rows, $next] = $this->readPage($qb, $limit, 's.id');
        return [array_map($this->payment(...), $rows), $next];
    }

    public function create(array $workspace, array $debt, string $uid): array {
        $row = [
            'workspace_id' => $workspace['id'],
            'workspace_key' => $workspace['key'],
            'title' => $debt['title'],
            'debtor_uid' => $debt['debtorId'],
            'creditor_uid' => $debt['creditorId'],
            'currency_code' => $workspace['currency'],
            'currency_decimals' => $workspace['decimals'],
            'amount_minor' => $debt['amountMinor'],
            'settled_minor' => 0,
            'incurred_on' => $debt['incurredOn'],
            'created_by' => $uid,
            'created_at' => $this->clock->getTime(),
        ];
        $id = $this->insert(self::DEBTS, $row);
        return $this->debt(['id' => $id] + $row);
    }

    /** Caller holds the operation transaction. A stale paid balance must never add a second payment. */
    public function settle(array $debt, int $newSettledMinor, array $payment, string $uid): array {
        $this->compareAndSet($debt, ['settled_minor' => $newSettledMinor]);
        $row = [
            'debt_id' => $debt['id'],
            'amount_minor' => $payment['amountMinor'],
            'paid_on' => $payment['paidOn'],
            'created_by' => $uid,
            'created_at' => $this->clock->getTime(),
        ];
        $id = $this->insert(self::SETTLEMENTS, $row);
        return $this->payment(['id' => $id] + $row);
    }

    public function settlement(int $debtId, int $settlementId): array {
        $qb = $this->db->getQueryBuilder();
        $cursor = $qb->select('s.*', 'r.reason AS reversal_reason')->from(self::SETTLEMENTS, 's')
            ->leftJoin('s', self::REVERSALS, 'r', $qb->expr()->eq('r.settlement_id', 's.id'))
            ->where($qb->expr()->eq('s.debt_id', $qb->createNamedParameter($debtId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('s.id', $qb->createNamedParameter($settlementId, IQueryBuilder::PARAM_INT)))
            ->executeQuery();
        try {
            $row = $cursor->fetch();
        } finally {
            $cursor->closeCursor();
        }
        if ($row === false) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if ($row['reversal_reason'] !== null) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        return $this->payment($row);
    }

    public function reverse(array $debt, array $payment, int $newSettledMinor, string $reason, string $uid): array {
        $this->compareAndSet($debt, ['settled_minor' => $newSettledMinor]);
        $row = ['settlement_id' => $payment['id'], 'reason' => $reason, 'reversed_by' => $uid, 'reversed_at' => $this->clock->getTime()];
        $this->insert(self::REVERSALS, $row);
        return ['settlementId' => $payment['id'], 'amountMinor' => $payment['amountMinor'], 'reason' => $reason,
            'reversedBy' => $uid, 'reversedAt' => $row['reversed_at']];
    }

    public function cancel(array $debt, string $reason, string $uid): void {
        $this->compareAndSet($debt, [
            'cancelled_by' => $uid,
            'cancelled_at' => $this->clock->getTime(),
            'cancel_reason' => $reason,
        ]);
    }

    private function scoped(int $workspaceId, string $workspaceKey): IQueryBuilder {
        $qb = $this->db->getQueryBuilder();
        return $qb->select('*')->from(self::DEBTS)
            ->where($qb->expr()->eq('workspace_id', $qb->createNamedParameter($workspaceId, IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('workspace_key', $qb->createNamedParameter($workspaceKey)));
    }

    private function readPage(IQueryBuilder $qb, int $limit, string $orderColumn = 'id'): array {
        $cursor = $qb->orderBy($orderColumn, 'ASC')->setMaxResults($limit + 1)->executeQuery();
        try {
            $rows = $cursor->fetchAll();
        } finally {
            $cursor->closeCursor();
        }
        if (count($rows) <= $limit) {
            return [$rows, null];
        }
        array_pop($rows);
        return [$rows, (int)$rows[$limit - 1]['id']];
    }

    private function insert(string $table, array $row): int {
        $qb = $this->db->getQueryBuilder();
        $qb->insert($table);
        foreach ($row as $column => $value) {
            $qb->setValue($column, $qb->createNamedParameter($value, is_int($value) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR));
        }
        $qb->executeStatement();
        return $qb->getLastInsertId();
    }

    private function compareAndSet(array $debt, array $values): void {
        $qb = $this->db->getQueryBuilder();
        $qb->update(self::DEBTS)
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($debt['id'], IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->eq('settled_minor', $qb->createNamedParameter($debt['settledMinor'], IQueryBuilder::PARAM_INT)))
            ->andWhere($qb->expr()->isNull('cancelled_at'));
        foreach ($values as $column => $value) {
            $qb->set($column, $qb->createNamedParameter($value, is_int($value) ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR));
        }
        if ($qb->executeStatement() !== 1) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
    }

    private function debt(array $row): array {
        $balance = new InternalDebt((int)$row['amount_minor'], (int)$row['settled_minor'], $row['incurred_on'], isset($row['cancelled_at']));
        return [
            'id' => (int)$row['id'], 'workspaceId' => (int)$row['workspace_id'],
            'title' => $row['title'], 'debtorId' => $row['debtor_uid'], 'creditorId' => $row['creditor_uid'],
            'currency' => $row['currency_code'], 'currencyDecimals' => (int)$row['currency_decimals'],
            'amountMinor' => $balance->amountMinor, 'settledMinor' => $balance->settledMinor,
            'outstandingMinor' => $balance->outstandingMinor(), 'status' => $balance->status(),
            'incurredOn' => $balance->incurredOn, 'createdBy' => $row['created_by'], 'createdAt' => (int)$row['created_at'],
            'cancelledBy' => $row['cancelled_by'] ?? null, 'cancelledAt' => isset($row['cancelled_at']) ? (int)$row['cancelled_at'] : null,
            'cancelReason' => $row['cancel_reason'] ?? null,
        ];
    }

    private function payment(array $row): array {
        $payment = [
            'id' => (int)$row['id'], 'amountMinor' => (int)$row['amount_minor'], 'paidOn' => $row['paid_on'],
            'createdBy' => $row['created_by'], 'createdAt' => (int)$row['created_at'],
        ];
        if (array_key_exists('reversal_reason', $row) && $row['reversal_reason'] !== null) {
            $payment['reversal'] = ['reason' => $row['reversal_reason'], 'reversedBy' => $row['reversed_by'], 'reversedAt' => (int)$row['reversed_at']];
        }
        return $payment;
    }
}
