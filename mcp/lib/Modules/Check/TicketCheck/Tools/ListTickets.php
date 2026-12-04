<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\TicketCheck\Presentation\TicketCheckResult;
use OCA\Mcp\Modules\Check\TicketCheck\Reading\TicketCheckReader;

final class ListTickets implements Tool {
    public function __construct(private TicketCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return TicketCheckToolDefinition::listTickets();
    }

    public function execute(array $arguments, ToolContext $context): array {
        return TicketCheckResult::structured($this->reader->listTickets($arguments, $context->userId));
    }
}
