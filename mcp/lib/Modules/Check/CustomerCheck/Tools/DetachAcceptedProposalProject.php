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

final class DetachAcceptedProposalProject implements WriteTool {
    private const ID = ['type' => 'integer', 'minimum' => 1];

    public function __construct(private CheckLocalWrite $writes, private CustomerCheckAcceptedProjectLinks $links) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'customercheck', 'customercheck_detach_accepted_proposal_project', 'edit',
            'Review and detach the exact proposal-to-project relationship while preserving the original acceptance and project.',
            CustomerCheckToolDefinition::company() + ['linkId' => self::ID, 'expectedVersion' => self::ID, 'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 500]],
            ['workspaceId', 'companyId', 'linkId', 'expectedVersion', 'reason'], ['projectcheck' => ['edit']], 'projectcheck',
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->links->detachSnapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(self::definition(), $arguments, $context->userId,
            $this->links->detachSnapshot(...), $this->links->detachApply(...), $this->links->authorizeDetach(...),
            CustomerCheckAcceptedProjectLinks::references(...));
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
