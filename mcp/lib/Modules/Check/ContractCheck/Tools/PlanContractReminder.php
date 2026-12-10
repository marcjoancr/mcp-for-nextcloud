<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Workflows\ContractReminderWorkflow;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Modules\Check\Workflows\WorkflowSteps;

final class PlanContractReminder implements Tool {
    public function __construct(private ContractReminderWorkflow $workflow) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'contractcheck',
            'contractcheck_plan_contract_reminder',
            'read',
            'Plan or resume a contract and renewal reminder with a separately confirmed draft, activation and Tasks stage. After a lost response use the original operation ID. The reminder is verified by its bound native task identity.',
            [
                'calendar' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
                'draft' => WorkflowSteps::input(CreateContractDraft::definition()),
                'contractId' => ['type' => 'integer', 'minimum' => 1],
                'draftOperationId' => WorkflowSteps::operationId(),
                'reminderOperationId' => WorkflowSteps::operationId(),
            ],
            ['calendar'],
            ['tasks' => ['create', 'edit']],
            'tasks',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->workflow->plan($arguments, $context->userId));
    }
}
