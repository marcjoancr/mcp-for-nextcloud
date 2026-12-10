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

final class CreateTreasuryAccount implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private BudgetCheckTreasury $treasury) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_create_treasury_account', 'create',
            'Review and create a native common or personal cash account with a declared opening amount and date.',
            TreasurySchema::OPENING,
            ['workspaceId', 'name', 'scope', 'currencyCode', 'openingBalanceMinor', 'openingEffectiveDate'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->treasury->accountSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->treasury->accountSnapshot(...),
            $this->treasury->createAccount(...), $this->treasury->authorizeAccount(...), BudgetCheckTreasury::accountReferences(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
