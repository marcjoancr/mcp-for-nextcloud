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
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckAcceptedProjectLinks;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;

final class LinkAcceptedProposalProject implements WriteTool {
    private const ID = ['type' => 'integer', 'minimum' => 1];

    public function __construct(private CheckLocalWrite $writes, private CustomerCheckAcceptedProjectLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'customercheck', 'customercheck_link_accepted_proposal_project', 'edit',
            'Link an exact accepted CustomerCheck proposal revision to an existing ProjectCheck project for the same linked customer. No project, contract, invoice or cash movement is created.',
            CustomerCheckToolDefinition::company() + ['proposalId' => self::ID, 'revision' => self::ID, 'acceptanceId' => self::ID, 'projectId' => self::ID],
            ['workspaceId', 'companyId', 'proposalId', 'revision', 'acceptanceId', 'projectId'], ['projectcheck' => ['edit']], 'projectcheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->attachSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->links->attachSnapshot(...), $this->links->attachApply(...), $this->links->authorizeAttach(...),
            CustomerCheckAcceptedProjectLinks::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
