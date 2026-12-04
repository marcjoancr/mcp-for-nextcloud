<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Reading;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BookingCheck\Access\BookingCheckAccess;
use OCA\Mcp\Modules\Check\BookingCheck\Integration\BookingCheckNativeServices;
use OCP\IDBConnection;

final class BookingCheckWaitlistReader {
    public const MAX_LIMIT = 50;
    public const MAX_OFFSET = 500;
    public const TARGET_TYPES = ['event', 'slot', 'series'];

    public function __construct(
        private BookingCheckAccess $access,
        private BookingCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function read(array $arguments, string $uid): array {
        $this->access->assertWaitlistAccess($uid);
        if (!$this->native->license()->hasFeature('waitlist')) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $type = $arguments['targetType'] ?? null;
        $id = $arguments['targetId'] ?? null;
        $limit = $arguments['limit'] ?? 20;
        $offset = $arguments['offset'] ?? 0;
        if (!in_array($type, self::TARGET_TYPES, true) || !is_int($id) || $id < 1
            || !is_int($limit) || $limit < 1 || $limit > self::MAX_LIMIT
            || !is_int($offset) || $offset < 0 || $offset > self::MAX_OFFSET) {
            throw new \InvalidArgumentException('Choose a BookingCheck target and a valid waitlist page.');
        }
        if ($this->native->waitlist()->offeringForTarget($type, $id) === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        // The pinned native mapper only has an unbounded findAll() that loads contact data and claim credentials.
        $query = $this->db->getQueryBuilder();
        $query->select('id', 'state', 'offer_expires_at')->from('bc_waitlist')
            ->where($query->expr()->eq('target_type', $query->createNamedParameter($type)))
            ->andWhere($query->expr()->eq('target_id', $query->createNamedParameter($id)))
            ->orderBy('id', 'ASC')->setFirstResult($offset)->setMaxResults($limit + 1);
        $cursor = $query->executeQuery();
        try {
            $rows = $cursor->fetchAll();
        } finally {
            $cursor->closeCursor();
        }
        $items = array_map(static fn (array $row): array => [
            'id' => (int)$row['id'],
            'state' => (string)$row['state'],
            'offerExpiresAt' => $row['offer_expires_at'] === null ? null
                : (new DateTimeImmutable($row['offer_expires_at'], new DateTimeZone('UTC')))->format(DateTimeInterface::ATOM),
        ], array_slice($rows, 0, $limit));
        $hasMore = count($rows) > $limit;
        return [
            'targetType' => $type, 'targetId' => $id, 'items' => $items, 'hasMore' => $hasMore,
            'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null,
        ];
    }
}
