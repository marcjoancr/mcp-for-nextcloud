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
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckReader;

/** Prepares a contract review task for the separate, confirmed Tasks writer. */
final class PrepareContractReviewTask implements Tool {
    public function __construct(private ContractCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::buildWithTasksGrant(
            'contractcheck_prepare_review_task',
            'Prepare arguments for a confirmed Tasks review task from a visible contract. This tool does not create the task; call tasks_create_task with the returned arguments and review its separate confirmation plan.',
            [
                'id' => ['type' => 'integer', 'minimum' => 1],
                'calendar' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
            ],
            ['id', 'calendar'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->reader->prepareReviewTask($arguments['id'], $arguments['calendar'], $context->userId));
    }
}
