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
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckReviewTaskOperations;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateReviewTask implements WriteTool {
    public function __construct(private ContractCheckReviewTaskOperations $writer) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('contractcheck', 'contractcheck_create_review_task', 'create',
            'Create a ContractCheck review task after a separate confirmation plan. Repeating the same operation recovers by its stable task identity and never issues a second DAV write.',
            [
                'contractId' => ['type' => 'integer', 'minimum' => 1],
                'revision' => ['type' => 'integer', 'minimum' => 0],
                'calendar' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1024],
                'confirm_shared' => ['type' => 'boolean'],
            ],
            ['contractId', 'revision', 'calendar'],
            ['tasks' => ['create']],
            'tasks',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writer->preview($arguments, $context->userId);
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writer->execute($arguments, $context->userId));
    }
}
