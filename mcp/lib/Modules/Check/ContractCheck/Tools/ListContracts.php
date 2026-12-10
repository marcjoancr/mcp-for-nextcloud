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

final class ListContracts implements Tool {
    public function __construct(private ContractCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::build(
            'contractcheck_list_contracts',
            'read',
            "Search visible ContractCheck contracts with bounded pagination and computed deadlines. Optional civil intervals filter notice, renewal or term-end dates within the current source page.",
            ContractCheckDefinitions::listProperties(),
            [],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->reader->list($arguments, $context->userId));
    }
}
