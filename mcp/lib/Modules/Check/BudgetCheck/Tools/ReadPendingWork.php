<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Reports\BudgetCheckPendingWork;
use OCA\Mcp\Modules\Check\BudgetCheck\Reports\PendingWorkCsv;

final class ReadPendingWork implements Tool {
    public function __construct(private BudgetCheckPendingWork $report) {}

    public static function definition(): ToolDefinition {
        return BudgetCheckQuery::definition(
            'budgetcheck_read_pending_work',
            'Read independently paged pending-work sources owned by one BudgetCheck workspace. Debt balances use an explicit civil cutoff; outstanding document amounts distinguish payment from collection; optional transaction pages preserve native planned/booked flags and receipt visibility limits; annual plans with an explicitly unknown price remain distinct from known zero.',
            [
                'format' => ['type' => 'string', 'enum' => ['json', 'csv'], 'description' => 'CSV contains the same authorized source pages and coverage.'],
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'throughDate' => InternalDebtSchema::DATE,
                'participantId' => InternalDebtSchema::MEMBER,
                'counterpartyId' => InternalDebtSchema::MEMBER,
                'debtAfterId' => ['type' => 'integer', 'minimum' => 0],
                'debtLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'documentsAfterId' => ['type' => 'integer', 'minimum' => 0],
                'documentsLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                'transactionFrom' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                'transactionTo' => ['type' => 'string', 'pattern' => '^\d{4}-\d{2}-\d{2}$'],
                'transactionOffset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                'transactionLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                'annualPlanCalendarYear' => ['type' => 'integer', 'minimum' => 1900, 'maximum' => 9999],
                'annualPlanAfterId' => ['type' => 'integer', 'minimum' => 0],
                'annualPlanLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
            ],
            ['workspaceId', 'throughDate'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $data = $this->report->read($arguments, $context->userId);
        if (($arguments['format'] ?? 'json') === 'csv') {
            $data['csv'] = PendingWorkCsv::render($data);
        }
        return ToolResult::json($data) + ['structuredContent' => $data];
    }
}
