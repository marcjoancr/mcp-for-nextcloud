<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckDossierLinks;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class LinkAcceptedProposalContract implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CustomerCheckDossierLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('customercheck', 'customercheck_link_accepted_proposal_contract', 'edit',
            'Link an exact accepted CustomerCheck proposal revision to an existing ContractCheck contract. This records a relationship only; it creates no contract or invoice.',
            CustomerCheckToolDefinition::company() + [
                'proposalId' => CustomerCheckToolDefinition::id('CustomerCheck commercial proposal ID.'),
                'revision' => CustomerCheckToolDefinition::id('Accepted proposal revision number.'),
                'acceptanceId' => CustomerCheckToolDefinition::id('CustomerCheck acceptance ID.'),
                'contractId' => CustomerCheckToolDefinition::id('ContractCheck contract ID.'),
            ], ['workspaceId', 'companyId', 'proposalId', 'revision', 'acceptanceId', 'contractId'], ['contractcheck' => ['edit']], 'contractcheck');
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->attachContractSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->links->attachContractSnapshot(...), $this->links->attachApply(...), $this->links->authorizeAttachContract(...),
            CustomerCheckDossierLinks::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
