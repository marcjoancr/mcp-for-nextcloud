<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckProposalEvidence;

/** Read current actor-authorized Files evidence for one exact revision. */
final class ReadCommercialProposalEvidence implements Tool {
    public function __construct(private CustomerCheckProposalEvidence $evidence) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'customercheck',
            'customercheck_read_commercial_proposal_evidence',
            'read',
            Translator::t('Read available Files evidence linked to one exact immutable commercial proposal version. File identity is omitted if access, location, or ETag changed.'),
            CustomerCheckToolDefinition::company() + [
                'proposalId' => CustomerCheckToolDefinition::id(Translator::t('CustomerCheck commercial proposal ID.')),
                'revision' => ['type' => 'integer', 'minimum' => 1],
            ],
            [...array_keys(CustomerCheckToolDefinition::company()), 'proposalId', 'revision'],
            ['files' => ['read']],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->evidence->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
