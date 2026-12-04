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
use OCA\Mcp\Modules\Check\ContractCheck\Writing\ContractCheckDocuments;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class LinkContractDocument implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckDocuments $documents) {}
    public static function definition(): ToolDefinition {
        $definition = ContractCheckDefinitions::build('contractcheck_link_document', 'edit', 'Link a file readable by the authenticated user to an editable ContractCheck contract after confirmation.', [
            'contractId' => ['type' => 'integer', 'minimum' => 1],
            'fileId' => ['type' => 'integer', 'minimum' => 1],
            'kind' => ['type' => 'string', 'enum' => ['contract', 'amendment', 'termination', 'invoice', 'other']],
        ], ['contractId', 'fileId', 'kind']);
        return new ToolDefinition($definition->name, $definition->module, $definition->operation, $definition->description,
            $definition->inputSchema, $definition->app, grantAllOf: ['files' => ['read']]);
    }
    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->documents->snapshot(...));
    }
    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->documents->snapshot(...), $this->documents->apply(...), $this->documents->authorize(...), $this->documents->references(...)));
    }
}
