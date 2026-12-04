<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BookingCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BookingCheck\Presentation\BookingCheckResult;
use OCA\Mcp\Modules\Check\BookingCheck\Reading\BookingCheckWaitlistReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListWaitlist implements Tool {
    public function __construct(private BookingCheckWaitlistReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'bookingcheck', 'bookingcheck_list_waitlist', 'read',
            'List waitlist entries and offer expiry for one BookingCheck event, slot or series. Requires native BookingCheck administrator access and an active waitlist license.',
            [
                'targetType' => ['type' => 'string', 'enum' => BookingCheckWaitlistReader::TARGET_TYPES],
                'targetId' => ['type' => 'integer', 'minimum' => 1],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => BookingCheckWaitlistReader::MAX_LIMIT],
                'offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => BookingCheckWaitlistReader::MAX_OFFSET],
            ],
            ['targetType', 'targetId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return BookingCheckResult::structured($this->reader->read($arguments, $context->userId));
    }
}
