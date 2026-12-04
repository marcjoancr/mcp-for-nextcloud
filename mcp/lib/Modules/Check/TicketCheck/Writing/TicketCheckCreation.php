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

/** Creates helpdesk tickets through TicketCheck's native service without customer notification. */
final class TicketCheckCreation {
    public function __construct(private TicketCheckAccess $access, private TicketCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->assertCreateAccess($uid);
        $title = trim($arguments['title']);
        $description = trim($arguments['description']);
        if ($title === '' || $description === '') {
            throw new \InvalidArgumentException('Ticket title and description cannot be empty.');
        }
        return ['ticket' => [
            'title' => $title,
            'description' => $description,
            'priority' => $arguments['priority'],
        ]];
    }

    public function apply(array $state, string $uid): array {
        $ticket = $state['ticket'];
        $created = $this->native->ticketService()->createTicket([
            'title' => $ticket['title'],
            'description' => $ticket['description'],
            'priority' => $ticket['priority'],
        ], false);
        return ['ticket' => ['id' => (int)$created->getId(), 'number' => (string)$created->getTicketNumber()]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertCreateAccess($uid);
        if (!isset($privateRefs['ticketcheck_ticket_id'])) {
            return;
        }
        try {
            $ticket = $this->native->ticketService()->getActiveTicket($privateRefs['ticketcheck_ticket_id']);
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $permissions = $this->native->permissions();
        if (!$permissions->canViewTicketWithProjectAccess($ticket)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        $id = $result['ticket']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('TicketCheck did not return a valid ticket ID.');
        }
        return ['ticketcheck_ticket_id' => $id];
    }
}
