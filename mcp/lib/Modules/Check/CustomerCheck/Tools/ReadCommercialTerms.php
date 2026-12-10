<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckCommercialTerms;

final class ReadCommercialTerms implements Tool {
    public function __construct(private CustomerCheckCommercialTerms $terms) {}

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_read_commercial_terms',
            'read',
            'Read the CustomerCheck company’s current commercial commitment and a page of its immutable revisions, including cadence, exact price and certainty of its billing date.',
            CustomerCheckToolDefinition::company() + [
                'beforeRevision' => ['type' => 'integer', 'minimum' => 1],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            ['workspaceId', 'companyId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->terms->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
