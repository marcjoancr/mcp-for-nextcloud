<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckRenewalTaskOperations;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ManageRenewalTask implements WriteTool {
    public function __construct(private ContractCheckRenewalTaskOperations $operations) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'contractcheck',
            'contractcheck_upsert_renewal_task',
            'create',
            'Create or update one confirmed ContractCheck renewal task in the actor and contract bound writable Tasks calendar. Replaying an operation reconciles its deterministic VTODO identity without another write.',
            [
                'contractId' => ['type' => 'integer', 'minimum' => 1],
                'revision' => ['type' => 'integer', 'minimum' => 0],
                'calendar' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
                'confirm_shared' => ['type' => 'boolean'],
            ],
            ['contractId', 'revision', 'calendar'],
            ['tasks' => ['create', 'edit']],
            'tasks',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->operations->preview($arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->operations->execute($arguments, $context->userId));
    }
}
