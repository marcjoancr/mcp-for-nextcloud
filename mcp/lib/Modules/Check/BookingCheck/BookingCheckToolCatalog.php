<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\BookingCheck\Tools\ListUpcomingEvents;
use OCA\Mcp\Modules\Check\BookingCheck\Tools\ListWaitlist;
use OCA\Mcp\Modules\Check\BookingCheck\Tools\CreateOfferingDraft;
use OCA\Mcp\Modules\Check\BookingCheck\Tools\DeclineWaitlistEntry;

final class BookingCheckToolCatalog {
    /** @return list<class-string<Tool>> */
    public static function classes(): array {
        return [ListUpcomingEvents::class, CreateOfferingDraft::class, ListWaitlist::class, DeclineWaitlistEntry::class];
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
