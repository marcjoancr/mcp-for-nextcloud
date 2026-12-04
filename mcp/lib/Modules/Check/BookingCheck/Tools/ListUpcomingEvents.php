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
use OCA\Mcp\Modules\Check\BookingCheck\Reading\BookingCheckReader;

final class ListUpcomingEvents implements Tool {
    public function __construct(private BookingCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return BookingCheckToolDefinition::listUpcomingEvents();
    }

    public function execute(array $arguments, ToolContext $context): array {
        return BookingCheckResult::structured($this->reader->listUpcomingEvents($arguments, $context->userId));
    }
}
