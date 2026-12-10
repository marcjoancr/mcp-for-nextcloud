<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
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

final class DetachAcceptedProposalContract implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private CustomerCheckDossierLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build('customercheck', 'customercheck_detach_accepted_proposal_contract', 'edit',
            'Review and detach an accepted-proposal-to-contract relationship while preserving the original acceptance and contract.',
            CustomerCheckToolDefinition::company() + [
                'linkId' => CustomerCheckToolDefinition::id('CustomerCheck dossier-link ID.'),
                'expectedVersion' => CustomerCheckToolDefinition::id('Current dossier-link version.'),
                'reason' => CustomerCheckToolDefinition::text(500),
            ], ['workspaceId', 'companyId', 'linkId', 'expectedVersion', 'reason'], ['contractcheck' => ['edit']], 'contractcheck');
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->detachContractSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->links->detachContractSnapshot(...), $this->links->detachApply(...), $this->links->authorizeDetachContract(...),
            CustomerCheckDossierLinks::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
