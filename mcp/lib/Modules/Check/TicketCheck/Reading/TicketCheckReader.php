<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Reading;

use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;

final class TicketCheckReader {
    private const MAX_LIMIT = 50;
    private const MAX_OFFSET = 10000;

    public function __construct(
        private TicketCheckAccess $access,
        private TicketCheckNativeServices $native,
    ) {}

    public function listTickets(array $arguments, string $uid): array {
        $this->access->assertReadAccess($uid);
        $limit = $this->limit($arguments['limit'] ?? 20);
        $offset = $this->offset($arguments['offset'] ?? 0);
        $rows = $this->native->tickets()->findAll($limit + 1, $offset);
        $hasMore = count($rows) > $limit;
        $items = array_map(
            self::ticket(...),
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

    public function listTicketActivity(array $arguments, string $uid): array {
        $ticketId = $arguments['ticketId'] ?? null;
        if (!is_int($ticketId) || $ticketId < 1) {
            throw new \InvalidArgumentException('A positive TicketCheck ticket ID is required.');
        }
        $ticket = $this->access->activityTarget($uid, $ticketId);
        $limit = $this->limit($arguments['limit'] ?? 20);
        $offset = $this->offset($arguments['offset'] ?? 0);
        // Explicitly exclude internal notes and deleted comments from the native service result.
        $comments = $this->native->ticketService()->getComments((int)$ticket->getId(), false, false);
        $hasMore = count($comments) > $offset + $limit;
        return [
            'ticketId' => (int)$ticket->getId(),
            'items' => array_map(self::activity(...), array_slice($comments, $offset, $limit)),
            'total' => count($comments),
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null,
        ];
    }

    private function limit(mixed $limit): int {
        if (!is_int($limit) || $limit < 1) {
            throw new \InvalidArgumentException('The ticket list limit must be a positive integer.');
        }
        return min(self::MAX_LIMIT, $limit);
    }

    private function offset(mixed $offset): int {
        if (!is_int($offset) || $offset < 0) {
            throw new \InvalidArgumentException('The ticket list offset must be a non-negative integer.');
        }
        return min(self::MAX_OFFSET, $offset);
    }

    /** @return array{id: int, number: string, title: string, status: string, priority: string, updatedAt: string|null} */
    private static function ticket(object $ticket): array {
        $updatedAt = $ticket->getUpdatedAt();
        return [
            'id' => (int)$ticket->getId(),
            'number' => (string)$ticket->getTicketNumber(),
            'title' => (string)$ticket->getTitle(),
            'status' => (string)$ticket->getStatus(),
            'priority' => (string)$ticket->getPriority(),
            'updatedAt' => $updatedAt instanceof \DateTimeInterface
                ? $updatedAt->format(\DateTimeInterface::ATOM)
                : null,
        ];
    }

    /** @return array{id:int,author:string,content:string,contentTruncated:bool,createdAt:string|null} */
    private static function activity(object $comment): array {
        $createdAt = $comment->getCreatedAt();
        $content = (string)$comment->getContent();
        $truncated = strlen($content) > 4096;
        return [
            'id' => (int)$comment->getId(),
            'author' => (string)$comment->getAuthorName(),
            'content' => $truncated ? mb_strcut($content, 0, 4096, 'UTF-8') : $content,
            'contentTruncated' => $truncated,
            'createdAt' => $createdAt instanceof \DateTimeInterface ? $createdAt->format(\DateTimeInterface::ATOM) : null,
        ];
    }
}
