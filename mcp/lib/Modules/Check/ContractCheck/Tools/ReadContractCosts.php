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
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckCostPartyReader;

final class ReadContractCosts implements Tool {
    public function __construct(private ContractCheckCostPartyReader $reader) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::build('contractcheck_read_costs', 'read',
            'Read native cost entries for one visible ContractCheck contract. The native cost-viewer permission is required; amounts remain integer minor units with their ISO currency.',
            [
                'contractId' => ['type' => 'integer', 'minimum' => 1],
                'afterId' => ['type' => 'integer', 'minimum' => 0],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ], ['contractId']);
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->reader->costs($arguments['contractId'], $context->userId, $arguments['afterId'] ?? 0, $arguments['limit'] ?? 50));
    }
}
