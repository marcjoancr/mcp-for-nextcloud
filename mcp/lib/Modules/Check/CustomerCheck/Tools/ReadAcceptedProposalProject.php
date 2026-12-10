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
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckAcceptedProjectLinks;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ReadAcceptedProposalProject implements Tool {
    private const ID = ['type' => 'integer', 'minimum' => 1];

    public function __construct(private CustomerCheckAcceptedProjectLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'customercheck', 'customercheck_read_accepted_proposal_project', 'read',
            'Read the authorized ProjectCheck project associated with one exact accepted proposal revision, including the native link history.',
            CustomerCheckToolDefinition::company() + ['proposalId' => self::ID, 'revision' => self::ID, 'acceptanceId' => self::ID],
            ['workspaceId', 'companyId', 'proposalId', 'revision', 'acceptanceId'], ['projectcheck' => ['read']], 'projectcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->links->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
