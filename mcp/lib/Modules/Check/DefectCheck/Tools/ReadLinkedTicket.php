<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\DefectCheck\Reading\DefectCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadLinkedTicket implements Tool {
    public function __construct(private DefectCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('defectcheck', 'defectcheck_read_linked_ticket', 'read',
            'Read the TicketCheck status for a DefectCheck report when you may view both records.',
            ['reportId' => ['type' => 'integer', 'minimum' => 1]], ['reportId'], ['ticketcheck' => ['read']], 'ticketcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->reader->linkedTicket($arguments['reportId'], $context->userId);
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
