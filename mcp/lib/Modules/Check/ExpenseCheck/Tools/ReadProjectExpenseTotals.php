<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ExpenseCheck\Presentation\ExpenseCheckResult;
use OCA\Mcp\Modules\Check\ExpenseCheck\Reading\ProjectExpenseTotalsReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadProjectExpenseTotals implements Tool {
    public function __construct(private ProjectExpenseTotalsReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'expensecheck',
            'expensecheck_read_project_expense_totals',
            'read',
            'Read approved and settled ExpenseCheck totals by currency for a ProjectCheck project. Claimants, claim lines, merchants, and receipts are omitted. ProjectCheck access is required.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Existing ProjectCheck project ID you may access.'],
                'from' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$', 'description' => 'Optional inclusive start date (YYYY-MM-DD), matched against claim submission date.'],
                'to' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$', 'description' => 'Optional inclusive end date (YYYY-MM-DD), matched against claim submission date.'],
            ],
            ['projectId'],
            ['projectcheck' => ['read']],
            'projectcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ExpenseCheckResult::structured($this->reader->read($arguments, $context->userId));
    }
}
