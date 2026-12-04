<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BookingCheck\Presentation\BookingCheckResult;
use OCA\Mcp\Modules\Check\BookingCheck\Writing\BookingCheckWaitlistRemoval;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class DeclineWaitlistEntry implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BookingCheckWaitlistRemoval $removal) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'bookingcheck', 'bookingcheck_decline_waitlist_entry', 'delete',
            'Decline one BookingCheck waitlist entry after confirmation. If it holds a seat, the native app releases the seat, offers it to the next eligible person and queues the native notification email; this operation can change allocation and send an email.',
            ['waitlistEntryId' => ['type' => 'integer', 'minimum' => 1]],
            ['waitlistEntryId'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->removal->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return BookingCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->removal->snapshot(...), $this->removal->apply(...),
            $this->removal->authorize(...), $this->removal->references(...),
        ));
    }
}
