<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\AddInternalNote;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\AssignTicket;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\CreateTicket;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\CreateCustomerSupportTicket;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\ListTickets;
use OCA\Mcp\Modules\Check\TicketCheck\Tools\ListTicketActivity;

final class TicketCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListTickets::class, ListTicketActivity::class, AddInternalNote::class, AssignTicket::class, CreateTicket::class,
            CreateCustomerSupportTicket::class];
    }

    /** @return array<string, array<string, mixed>> */
    public static function definitions(): array {
        $definitions = [];
        foreach (self::classes() as $tool) {
            $definition = $tool::definition();
            if (isset($definitions[$definition->name])) {
                throw new \LogicException('Duplicate tool: ' . $definition->name);
            }
            $definitions[$definition->name] = $definition->toArray();
        }
        return $definitions;
    }
}
