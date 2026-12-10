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

final class ListContractParties implements Tool {
    public function __construct(private ContractCheckCostPartyReader $reader) {}

    public static function definition(): ToolDefinition {
        return ContractCheckDefinitions::build('contractcheck_list_parties', 'read',
            'Search ContractCheck’s organization-shared party directory. Archived rows are omitted unless explicitly requested; native output is capped at 500 rows.',
            [
                'search' => ['type' => ['string', 'null'], 'maxLength' => 255],
                'includeArchived' => ['type' => 'boolean'],
            ], []);
    }

    public function execute(array $arguments, ToolContext $context): array {
        return ContractCheckResult::structured($this->reader->parties($arguments, $context->userId));
    }
}
