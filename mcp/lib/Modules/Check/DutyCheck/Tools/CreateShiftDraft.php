<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\DutyCheck\Presentation\DutyCheckResult;
use OCA\Mcp\Modules\Check\DutyCheck\Writing\DutyCheckShiftDrafts;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class CreateShiftDraft implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private DutyCheckShiftDrafts $drafts) {}

    public static function definition(): ToolDefinition {
        return DutyCheckToolDefinition::createShiftDraft();
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return DutyCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId,
            $this->drafts->snapshot(...), $this->drafts->apply(...),
            $this->drafts->authorize(...), $this->drafts->references(...),
        ));
    }
}
