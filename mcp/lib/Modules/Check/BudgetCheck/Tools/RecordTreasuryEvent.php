<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\BudgetCheckTreasury;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class RecordTreasuryEvent implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTreasury $treasury) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_record_treasury_event', 'create',
            'Review and record a completed treasury event, showing the effects on each account. Reuse its stable identity for retries. No transfer or commercial ledger entry is made.',
            TreasurySchema::EVENT,
            ['workspaceId', 'eventIdentity', 'eventKind', 'eventDate', 'amountMinor'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->treasury->eventSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->treasury->eventSnapshot(...),
            $this->treasury->confirmEvent(...), $this->treasury->authorizeEvent(...), BudgetCheckTreasury::eventReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
