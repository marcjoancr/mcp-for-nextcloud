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
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckDocumentReader;

final class ListContractDocuments implements Tool {
    public function __construct(private ContractCheckDocumentReader $reader) {}
    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::buildWithFilesGrant('contractcheck_list_documents',
            'List documents linked to a visible contract that are readable and in the current Files scope.',
            ['contractId' => ['type' => 'integer', 'minimum' => 1]], ['contractId']);
    }
    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->reader->list($arguments['contractId'], $context->userId));
    }
}
