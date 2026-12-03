<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Tools;

use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Mcp\Tools\ToolDefinition;

final class BookingCheckToolDefinition {
    public static function listUpcomingEvents(): ToolDefinition {
        return CheckToolDefinition::build(
            'bookingcheck',
            'bookingcheck_list_upcoming_events',
            'read',
            'List a bounded page of upcoming scheduled events for one BookingCheck offering, with remaining seat capacity and no buyer details.',
            [
                'offeringId' => ['type' => 'integer', 'minimum' => 1],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 500],
            ],
            ['offeringId'],
        );
    }
}
