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
    public static function listTicketActivity(): ToolDefinition {
        return new ToolDefinition(
            'ticketcheck_list_ticket_activity',
            'ticketcheck',
            'read',
            'List a bounded page of customer-visible comments for a TicketCheck ticket you may access. Internal notes and deleted comments are excluded.',
            [
                'type' => 'object',
                'properties' => [
                    'ticketId' => ['type' => 'integer', 'minimum' => 1],
                    'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                    'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                ],
                'required' => ['ticketId'],
                'additionalProperties' => false,
            ],
            'ticketcheck',
        );
    }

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

    public static function assignTicket(): ToolDefinition {
        return CheckToolDefinition::build(
            'ticketcheck',
            'ticketcheck_assign_ticket',
            'edit',
            'Assign an accessible TicketCheck ticket to an eligible user after confirmation. TicketCheck may send its native assignment email and companion notification.',
            [
                'ticketId' => ['type' => 'integer', 'minimum' => 1],
                'assigneeUid' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            ],
            ['ticketId', 'assigneeUid'],
        );
    }

    public static function createTicket(): ToolDefinition {
        return CheckToolDefinition::build(
            'ticketcheck',
            'ticketcheck_create_ticket',
            'create',
            'Create a TicketCheck ticket for the current agent. The native notification is disabled; the customer is not emailed.',
            [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50000],
                'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent']],
            ],
            ['title', 'description', 'priority'],
        );
    }

    public static function createCustomerSupportTicket(): ToolDefinition {
        return CheckToolDefinition::build(
            'ticketcheck',
            'ticketcheck_create_customer_support_ticket',
            'create',
            'Create a TicketCheck ticket for a visible CustomerCheck company that is linked to a native TicketCheck customer. Customer notification is disabled.',
            [
                'workspaceId' => ['type' => 'integer', 'minimum' => 1],
                'companyId' => ['type' => 'integer', 'minimum' => 1],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'description' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 50000],
                'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'urgent']],
            ],
            ['workspaceId', 'companyId', 'title', 'description', 'priority'],
            ['customercheck' => ['read']],
            'customercheck',
        );
    }
}
