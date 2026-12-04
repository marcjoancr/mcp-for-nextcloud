<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\TicketCheck\Access\TicketCheckAccess;
use OCA\Mcp\Modules\Check\TicketCheck\Integration\TicketCheckNativeServices;

/** Adds internal-only notes through TicketCheck's native locked comment service. */
final class TicketCheckInternalNotes {
    public function __construct(
        private TicketCheckAccess $access,
        private TicketCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $requestedTicketId = $arguments['ticketId'];
        $content = trim($arguments['content']);
        if ($content === '') {
            throw new \InvalidArgumentException('Internal note content cannot be empty.');
        }

        $ticket = $this->access->internalNoteTarget($uid, $requestedTicketId);
        return [
            'target' => [
                'requestedTicketId' => $requestedTicketId,
                'ticketId' => (int)$ticket->getId(),
                'number' => (string)$ticket->getTicketNumber(),
                'title' => (string)$ticket->getTitle(),
            ],
            'note' => [
                'visibility' => 'internal',
                'content' => $content,
            ],
        ];
    }

    public function apply(array $state, string $uid): array {
        $targetId = $state['target']['ticketId'];
        $comment = $this->native->ticketService()->addComment(
            $targetId,
            $state['note']['content'],
            true,
            false,
            function (object $ticket) use ($uid, $targetId): void {
                if ((int)$ticket->getId() !== $targetId) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
                $this->access->assertTicketInternalNoteAccess($uid, $ticket);
            },
        );

        return ['note' => [
            'ticketId' => $targetId,
            'commentId' => (int)$comment->getId(),
            'visibility' => 'internal',
        ]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $ticket = $this->access->internalNoteTarget($uid, (int)$arguments['ticketId']);
        $ticketId = (int)$ticket->getId();
        if (isset($privateRefs['ticketcheck_ticket_id'])
            && $privateRefs['ticketcheck_ticket_id'] !== $ticketId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        $commentId = $privateRefs['ticketcheck_comment_id'] ?? null;
        if ($commentId === null) {
            return;
        }
        try {
            $comment = $this->native->comments()->find($commentId);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if ((int)$comment->getTicketId() !== $ticketId || !$comment->getIsInternal() || $comment->getDeletedAt() !== null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        $ticketId = $result['note']['ticketId'] ?? null;
        $commentId = $result['note']['commentId'] ?? null;
        if (!is_int($ticketId) || $ticketId < 1 || !is_int($commentId) || $commentId < 1) {
            throw new \LogicException('TicketCheck did not return valid internal note references.');
        }
        return [
            'ticketcheck_ticket_id' => $ticketId,
            'ticketcheck_comment_id' => $commentId,
        ];
    }
}
