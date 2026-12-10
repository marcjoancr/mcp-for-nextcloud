<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Tools;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCA\Mcp\Modules\Check\BudgetCheck\Reports\LinkedProjectPeriod;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadProjectOperations implements Tool {
    /** @param Closure(string, int):array $projectForActor */
    public function __construct(
        private BudgetCheckReader $reader,
        private Closure $projectForActor,
        private ?LinkedProjectPeriod $linkedPeriod = null,
    ) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'budgetcheck', 'budgetcheck_read_project_operations', 'read',
            'Read a BudgetCheck project workspace and a ProjectCheck project chosen by their exact IDs. Returns separate native summaries for the supplied IDs. Optionally verify the native association for a calendar month and include separate pages of booked movements and permitted team hours. The linked period includes the exact booked workspace result, team-hours coverage and a confirmed margin only while a native completed-period review matches the current booked entries and team time. Optionally add a source page of workspace documents and recorded payments for one document.',
            [
                'workspaceId' => BudgetCheckQuery::workspaceId(),
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'yearMonth' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}$'],
                'verifyStoredLink' => ['type' => 'boolean'],
                'detailLimit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                'ledgerOffset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                'timeOffset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000],
                'includeDocumentEvidence' => ['type' => 'boolean'],
                'documentAfterId' => ['type' => 'integer', 'minimum' => 0],
                'paymentDocumentId' => ['type' => 'integer', 'minimum' => 1],
                'paymentAfterId' => ['type' => 'integer', 'minimum' => 0],
            ],
            ['workspaceId', 'projectId'],
            ['projectcheck' => ['read']],
            'projectcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $budget = $this->reader->readProjectSummary($arguments, $context->userId);
        $project = ($this->projectForActor)($context->userId, $arguments['projectId']);
        $result = ['budgetcheck' => $budget, 'projectcheck' => $project];
        if (($arguments['verifyStoredLink'] ?? false) === true) {
            if (!isset($arguments['yearMonth']) || $this->linkedPeriod === null) {
                throw new \InvalidArgumentException('Choose a calendar month for the linked project report.');
            }
            $result['linkedPeriod'] = $this->linkedPeriod->read($arguments, $budget, $project, $context->userId);
        }
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
