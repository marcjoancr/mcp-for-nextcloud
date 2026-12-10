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

final class CancelCashCommitment implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckCashCommitments $cash) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_cancel_cash_commitment', 'edit',
            'Review cancellation of one mistaken open cash expectation. Cancellation preserves the reason, original expectation and native history.',
            [
                'workspaceId' => TreasurySchema::ID, 'commitmentId' => TreasurySchema::ID,
                'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500], 'expectedVersion' => TreasurySchema::ID,
            ],
            ['workspaceId', 'commitmentId', 'reason', 'expectedVersion'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->cash->cancelSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->cash->cancelSnapshot(...), $this->cash->cancelApply(...), $this->cash->authorizeCancel(...),
            BudgetCheckCashCommitments::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
