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
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class UnlinkContractDocument implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ContractCheckDocuments $documents) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'contractcheck', 'contractcheck_unlink_document', 'edit',
            'Review and remove a native document link from a ContractCheck contract. The original remains in Nextcloud Files.',
            ['contractId' => ['type' => 'integer', 'minimum' => 1], 'documentId' => ['type' => 'integer', 'minimum' => 1]],
            ['contractId', 'documentId'],
            ['files' => ['read']],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->documents->unlinkSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->documents->unlinkSnapshot(...),
            $this->documents->unlink(...), $this->documents->authorizeUnlink(...), $this->documents->unlinkReferences(...),
        ));
    }
}
