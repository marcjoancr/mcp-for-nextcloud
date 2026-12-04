<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\AudioCheck\Reading;

use OCA\Mcp\Modules\Check\AudioCheck\Access\AudioCheckAccess;
use OCP\IDBConnection;
use OCA\Mcp\Modules\Check\AudioCheck\Presentation\AudioCheckResult;

final class AudioCheckPlaylistReader {
    public function __construct(
        private AudioCheckAccess $access,
        private IDBConnection $db,
    ) {}

    public function listOwn(array $arguments, string $uid): array {
        $this->access->assertAppAccess($uid);
        $limit = max(1, min(50, $arguments['limit'] ?? 20));
        $offset = max(0, min(10000, $arguments['offset'] ?? 0));
        // AudioCheck 1.3.15 offers no native pagination and its list counts tracks per row.
        $query = $this->db->getQueryBuilder();
        $result = $query->select('id', 'name', 'is_pinned')
            ->from('ac_playlists')
            ->where($query->expr()->eq('user_id', $query->createNamedParameter($uid)))
            ->orderBy('is_pinned', 'DESC')
            ->addOrderBy('name', 'ASC')
            ->addOrderBy('id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit + 1)
            ->executeQuery();
        try {
            $items = array_map(static fn (array $row): array => AudioCheckResult::playlist([
                'id' => (int)$row['id'],
                'name' => (string)$row['name'],
                'isPinned' => (int)$row['is_pinned'] === 1,
            ]), $result->fetchAll());
        } finally {
            $result->closeCursor();
        }
        $hasMore = count($items) > $limit;
        return [
            'items' => array_slice($items, 0, $limit),
            'nextOffset' => $hasMore && $offset + $limit <= 10000 ? $offset + $limit : null,
            'hasMore' => $hasMore,
        ];
    }
}
