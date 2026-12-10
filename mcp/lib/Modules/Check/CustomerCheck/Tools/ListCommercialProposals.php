<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckProposals;

final class ListCommercialProposals implements Tool {
    public function __construct(private CustomerCheckProposals $proposals) {}

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_list_commercial_proposals',
            'read',
            Translator::t('List current commercial proposals for one authorized company with a stable descending cursor.'),
            CustomerCheckToolDefinition::company() + [
                'beforeId' => CustomerCheckToolDefinition::id(Translator::t('Return proposal IDs below this cursor.')),
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            array_keys(CustomerCheckToolDefinition::company()),
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->proposals->list($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
