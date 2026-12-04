<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Reading;

use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCP\IDBConnection;

final class ExpenseCheckReader {
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 50;
    private const MAX_OFFSET = 10000;

    public function __construct(
        private ExpenseCheckAccess $access,
        private ExpenseCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function listOwnExpenses(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = $this->limit($arguments['limit'] ?? self::DEFAULT_LIMIT);
        $offset = $this->offset($arguments['offset'] ?? 0);
        $rows = $this->native->claims()->findFiltered(null, $uid, null, $limit + 1, $offset);
        $hasMore = count($rows) > $limit;
        $items = array_map(
            self::claim(...),
            array_slice($rows, 0, $limit),
        );

        return [
            'items' => $items,
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET
                ? $offset + $limit
                : null,
        ];
    }

    public function listOwnReceiptItems(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $claimId = $arguments['claimId'] ?? null;
        if ($claimId !== null) {
            if (!is_int($claimId) || $claimId < 1) {
                throw new \InvalidArgumentException('A positive own claim ID is required.');
            }
            $claim = $this->native->claims()->findByIdRaw($claimId);
            if ($claim === null || $claim->getUserId() !== $uid) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
        $limit = $this->limit($arguments['limit'] ?? self::DEFAULT_LIMIT);
        $offset = $this->offset($arguments['offset'] ?? 0);
        $attachmentsQuery = $this->db->getQueryBuilder();
        $attachmentsQuery->select('id', 'name', 'size', 'mime', 'claim_id', 'line_id')
            ->from('exp_attachments');
        if ($claimId === null) {
            $attachmentsQuery->where($attachmentsQuery->expr()->eq('inbox', $attachmentsQuery->createNamedParameter(1)))
                ->andWhere($attachmentsQuery->expr()->eq('uploaded_by', $attachmentsQuery->createNamedParameter($uid)));
        } else {
            $attachmentsQuery->where($attachmentsQuery->expr()->eq('claim_id', $attachmentsQuery->createNamedParameter($claimId)))
                ->andWhere($attachmentsQuery->expr()->eq('inbox', $attachmentsQuery->createNamedParameter(0)));
        }
        $attachmentsQuery->orderBy('id', 'DESC')->setFirstResult($offset)->setMaxResults($limit + 1);
        $attachmentCursor = $attachmentsQuery->executeQuery();
        try { $attachmentRows = $attachmentCursor->fetchAll(); } finally { $attachmentCursor->closeCursor(); }
        $attachments = array_map(static fn (array $row): array => [
            'id' => (int)$row['id'], 'name' => (string)$row['name'], 'size' => (int)$row['size'],
            'mime' => (string)$row['mime'], 'claimId' => $row['claim_id'] === null ? null : (int)$row['claim_id'],
            'lineId' => $row['line_id'] === null ? null : (int)$row['line_id'],
        ], array_slice($attachmentRows, 0, $limit));
        $hasMore = count($attachmentRows) > $limit;
        $result = [
            'claimId' => $claimId,
            'attachments' => $attachments,
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null,
        ];
        if ($claimId === null) {
            return $result;
        }

        $lineQuery = $this->db->getQueryBuilder();
        $lineQuery->select('id', 'line_type', 'occurred_on', 'merchant', 'amount_minor', 'reimbursable')
            ->from('exp_claim_lines')
            ->where($lineQuery->expr()->eq('claim_id', $lineQuery->createNamedParameter($claimId)))
            ->orderBy('sort', 'ASC')->addOrderBy('id', 'ASC')
            ->setFirstResult($offset)->setMaxResults($limit + 1);
        $lineCursor = $lineQuery->executeQuery();
        try { $lineRows = $lineCursor->fetchAll(); } finally { $lineCursor->closeCursor(); }
        $result['lines'] = array_map(static fn (array $row): array => [
            'id' => (int)$row['id'], 'type' => (string)$row['line_type'], 'date' => (string)$row['occurred_on'],
            'merchant' => $row['merchant'] === null ? null : (string)$row['merchant'],
            'amountMinor' => (int)$row['amount_minor'], 'reimbursable' => (bool)$row['reimbursable'],
        ], array_slice($lineRows, 0, $limit));
        $result['linesNextOffset'] = count($lineRows) > $limit && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null;
        return $result;
    }

    private function offset(mixed $offset): int {
        if (!is_int($offset) || $offset < 0) {
            throw new \InvalidArgumentException('The expense list offset must be a non-negative integer.');
        }
        return min(self::MAX_OFFSET, $offset);
    }

    private function limit(mixed $limit): int {
        if (!is_int($limit) || $limit < 1) {
            throw new \InvalidArgumentException('The expense list limit must be a positive integer.');
        }
        return min(self::MAX_LIMIT, $limit);
    }

    /** @return array{id: int, claimNumber: string, status: string, createdAt: string|null, currency: string, totalMinor: int} */
    private static function claim(object $claim): array {
        $createdAt = $claim->getCreatedAt();
        return [
            'id' => (int)$claim->getId(),
            'claimNumber' => (string)$claim->getClaimNo(),
            'status' => (string)$claim->getStatus(),
            'createdAt' => $createdAt instanceof \DateTimeInterface
                ? $createdAt->format(\DateTimeInterface::ATOM)
                : null,
            'currency' => (string)$claim->getCurrency(),
            'totalMinor' => (int)$claim->getTotalMinor(),
        ];
    }
}
