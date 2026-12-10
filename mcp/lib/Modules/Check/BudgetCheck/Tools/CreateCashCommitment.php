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

final class CreateCashCommitment implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckCashCommitments $cash) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_create_cash_commitment', 'create',
            'Review an explicit receipt or payment expectation in a common cash account. Keep an unknown date as null. The confirmed expectation affects only the outlook, and never creates an actual cash movement.',
            TreasurySchema::ACCOUNT + [
                'commitmentIdentity' => TreasurySchema::IDENTITY,
                'direction' => ['type' => 'string', 'enum' => ['inflow', 'outflow']],
                'amountMinor' => InternalDebtSchema::AMOUNT,
                'expectedDate' => ['type' => ['string', 'null'], 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'concept' => ['type' => 'string', 'maxLength' => 500],
            ],
            ['workspaceId', 'accountId', 'commitmentIdentity', 'direction', 'amountMinor', 'expectedDate'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->cash->createSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->cash->createSnapshot(...), $this->cash->createApply(...), $this->cash->authorizeCreate(...),
            BudgetCheckCashCommitments::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
