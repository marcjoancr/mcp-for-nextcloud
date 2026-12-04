<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ExpenseCheck\Presentation\ExpenseCheckResult;
use OCA\Mcp\Modules\Check\ExpenseCheck\Writing\ExpenseCheckDrafts;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateOwnExpenseDraft implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ExpenseCheckDrafts $drafts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'expensecheck',
            'expensecheck_create_own_expense_draft',
            'create',
            'Create a standard ExpenseCheck claim draft for the authenticated requester after confirmation.',
            [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 191],
                'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
            ],
            ['title', 'currency'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ExpenseCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...), $this->drafts->apply(...),
            $this->drafts->authorize(...), $this->drafts->references(...),
        ));
    }
}
