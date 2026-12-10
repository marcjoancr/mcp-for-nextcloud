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
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\BudgetCheckCashCommitments;
use OCA\Mcp\Modules\Check\BudgetCheck\Treasury\TreasurySchema;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ResolveCashCommitment implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckCashCommitments $cash) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_resolve_cash_commitment', 'edit',
            'Review an exact existing receipt or payment as the fulfillment of a cash expectation. Preserve both the expected date and the posted date. The actual event and ledger stay unchanged.',
            [
                'workspaceId' => TreasurySchema::ID, 'commitmentId' => TreasurySchema::ID,
                'eventId' => TreasurySchema::ID, 'expectedVersion' => TreasurySchema::ID,
            ],
            ['workspaceId', 'commitmentId', 'eventId', 'expectedVersion'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->cash->resolveSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->cash->resolveSnapshot(...), $this->cash->resolveApply(...), $this->cash->authorizeResolve(...),
            BudgetCheckCashCommitments::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
