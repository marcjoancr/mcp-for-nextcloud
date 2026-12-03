<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolDefinition;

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
}
