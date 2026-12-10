<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\CustomerCheck\Writing\CustomerCheckDossierLinks;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;

final class ReadDossierLinkHistory implements Tool {
    public function __construct(private CustomerCheckDossierLinks $links, private CheckSourceReader $source) {}

    public static function definition(): ToolDefinition {
        return CustomerCheckToolDefinition::build(
            'customercheck_read_dossier_link_history',
            'read',
            'Read native attachment and detachment history for one exact commercial dossier link. Both endpoints must remain visible. Includes the recorded actor, revision, date and correction reason.',
            CustomerCheckToolDefinition::company() + [
                'linkId' => ['type' => 'integer', 'minimum' => 1],
                'kind' => ['type' => 'string', 'enum' => ['opportunity', 'contract']],
            ],
            ['workspaceId', 'companyId', 'linkId', 'kind'],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        $uid = $context->userId;
        $endpoint = $arguments['kind'] === 'contract' ? 'contractcheck_read_contract' : 'customercheck_list_deals';
        if (!$this->source->allows($uid, $endpoint) || !$this->source->allows($uid, 'customercheck_read_commercial_proposal')) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $link = $this->links->readForAudit($arguments, $uid);
        $events = array_map(static fn (array $event): array => array_intersect_key($event, array_flip([
            'id', 'type', 'version', 'actorUid', 'reason', 'recordedAt',
        ])), $link['history']);
        $result = [
            'workspaceId' => $arguments['workspaceId'],
            'companyId' => $link['companyId'],
            'linkId' => $link['id'],
            'kind' => $link['kind'],
            'state' => $link['state'],
            'proposalId' => $link['proposalId'],
            'dealId' => $link['dealId'],
            'contractId' => $link['contractId'],
            'acceptedRevision' => $link['revision'],
            'source' => 'customercheck_commercial_dossier',
            'events' => $events,
        ];
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
