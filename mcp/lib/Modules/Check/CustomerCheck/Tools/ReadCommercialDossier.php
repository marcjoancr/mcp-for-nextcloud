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
use OCA\Mcp\Modules\Check\CustomerCheck\Reading\CommercialDossier;

final class ReadCommercialDossier implements Tool {
    public function __construct(private CommercialDossier $dossier) {}

    public static function definition(): ToolDefinition {
        $id = ['type' => 'integer', 'minimum' => 1];
        $offset = ['type' => 'integer', 'minimum' => 0, 'maximum' => 10000];
        return CustomerCheckToolDefinition::build(
            'customercheck_read_commercial_dossier',
            'read',
            'Read one company with independently paged opportunities, activities, proposals and recorded links to projects, contracts and their accessible documents. Source permissions and tool selection apply to every section.',
            CustomerCheckToolDefinition::company() + [
                'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20],
                'dealOffset' => $offset, 'activityOffset' => $offset, 'proposalBeforeId' => $id,
                'opportunityLinkBeforeId' => $id, 'projectBeforeId' => $id, 'contractBeforeId' => $id,
                'proposalId' => $id, 'proposalRevision' => $id,
            ],
            ['workspaceId', 'companyId'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->dossier->read($arguments, $context->userId);
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
