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

final class ReadCommercialProposal implements Tool {
    public function __construct(private CustomerCheckProposals $proposals) {}

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_read_commercial_proposal',
            'read',
            'Read one company-scoped commercial proposal, its exact immutable revisions and explicit acceptance records. This does not imply billing or collection.',
            CustomerCheckToolDefinition::company() + [
                'proposalId' => CustomerCheckToolDefinition::id(Translator::t('CustomerCheck commercial proposal ID.')),
                'beforeRevision' => ['type' => 'integer', 'minimum' => 1],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
                'beforeRevision' => ['type' => 'integer', 'minimum' => 1],
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100],
            ],
            [...array_keys(CustomerCheckToolDefinition::company()), 'proposalId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->proposals->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
