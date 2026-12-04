<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class TicketCheckToolDefinition {
    public static function listTickets(): ToolDefinition {
        return new ToolDefinition(
            'ticketcheck_list_tickets',
            'ticketcheck',
            'read',
            'List a bounded page of TicketCheck tickets visible to helpdesk staff. Ticket details, customer data, and comments are omitted.',
            [
                'type' => 'object',
                'properties' => [
                    'limit' => [
                        'type' => 'integer',
                        'minimum' => 1,
                        'maximum' => 50,
                    ],
                    'offset' => [
                        'type' => 'integer',
                        'minimum' => 0,
                        'maximum' => 10000,
                    ],
                ],
                'additionalProperties' => false,
            ],
            'ticketcheck',
        );
    }

    public static function addInternalNote(): ToolDefinition {
        return CheckToolDefinition::build(
            'ticketcheck',
            'ticketcheck_add_internal_note',
            'create',
            'Add a confirmed internal-only note to a TicketCheck ticket you may access. Customers are not notified and cannot see the note.',
            [
                'ticketId' => ['type' => 'integer', 'minimum' => 1],
                'content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
            ],
            ['ticketId', 'content'],
        );
    }
}
