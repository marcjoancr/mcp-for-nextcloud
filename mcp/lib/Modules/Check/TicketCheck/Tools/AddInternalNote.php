<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\TicketCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\TicketCheck\Presentation\TicketCheckResult;
use OCA\Mcp\Modules\Check\TicketCheck\Writing\TicketCheckInternalNotes;

final class AddInternalNote implements WriteTool {
    public function __construct(
        private CheckLocalWrite $writes,
        private TicketCheckInternalNotes $notes,
    ) {}

    public static function definition(): ToolDefinition {
        return TicketCheckToolDefinition::addInternalNote();
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->notes->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return TicketCheckResult::structured($this->writes->execute(
            self::definition(),
            $arguments,
            $context->userId,
            $this->notes->snapshot(...),
            $this->notes->apply(...),
            $this->notes->authorize(...),
            $this->notes->references(...),
        ));
    }
}
