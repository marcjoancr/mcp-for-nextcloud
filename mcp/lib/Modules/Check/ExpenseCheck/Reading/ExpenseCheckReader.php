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

final class ExpenseCheckReader {
    private const DEFAULT_LIMIT = 20;
    private const MAX_LIMIT = 50;
    private const MAX_OFFSET = 10000;

    public function __construct(
        private ExpenseCheckAccess $access,
        private ExpenseCheckNativeServices $native,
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

    private function limit(mixed $limit): int {
        if (!is_int($limit) || $limit < 1) {
            throw new \InvalidArgumentException('The expense list limit must be a positive integer.');
        }
        return min(self::MAX_LIMIT, $limit);
    }

    private function offset(mixed $offset): int {
        if (!is_int($offset) || $offset < 0) {
            throw new \InvalidArgumentException('The expense list offset must be a non-negative integer.');
        }
        return min(self::MAX_OFFSET, $offset);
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
