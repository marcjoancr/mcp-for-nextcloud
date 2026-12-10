<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Reading;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

final class CommercialDossier {
    /**
     * @param Closure(string, array, string):?array $readSource
     * @param Closure(string, array, string):?array $readLinks
     */
    public function __construct(private Closure $readSource, private Closure $readLinks) {}

    public function read(array $args, string $uid): array {
        $scope = ['workspaceId' => $args['workspaceId'], 'companyId' => $args['companyId']];
        $company = ($this->readSource)('customercheck_read_company', $scope, $uid)['company'] ?? null;
        if ($company === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        $page = $scope + ['limit' => $args['limit'] ?? 10];
        $proposalPage = isset($args['proposalBeforeId']) ? ['beforeId' => $args['proposalBeforeId']] : [];
        $sections = [
            'opportunities' => self::section(($this->readSource)('customercheck_list_deals', $page + ['offset' => $args['dealOffset'] ?? 0], $uid)),
            'activities' => self::section(($this->readSource)('customercheck_list_activities', $page + ['offset' => $args['activityOffset'] ?? 0], $uid)),
            'proposals' => self::section(($this->readSource)('customercheck_list_commercial_proposals', $page + $proposalPage, $uid)),
            'opportunityLinks' => self::section(($this->readLinks)('opportunity', $page + ['beforeId' => $args['opportunityLinkBeforeId'] ?? null], $uid)),
            'projects' => $this->linkedRecords('project', 'projectcheck_read_project', $page + ['beforeId' => $args['projectBeforeId'] ?? null], $uid),
            'contracts' => $this->linkedRecords('contract', 'contractcheck_read_contract', $page + ['beforeId' => $args['contractBeforeId'] ?? null], $uid),
        ];
        if (isset($args['proposalId'], $args['proposalRevision'])) {
            $sections['proposalEvidence'] = self::section(($this->readSource)('customercheck_read_commercial_proposal_evidence', $scope + [
                'proposalId' => $args['proposalId'], 'revision' => $args['proposalRevision'],
            ], $uid));
        } elseif (isset($args['proposalId']) || isset($args['proposalRevision'])) {
            throw new \InvalidArgumentException('Choose both a proposal and its exact revision to read its documents.');
        }

        return $scope + ['company' => $company, 'asOfUtc' => gmdate(DATE_ATOM), 'sections' => $sections];
    }

    private function linkedRecords(string $kind, string $tool, array $page, string $uid): array {
        $result = ($this->readLinks)($kind, $page, $uid);
        if ($result === null) {
            return self::section(null);
        }
        $items = [];
        foreach ($result['items'] as $link) {
            $field = $kind . 'Id';
            $id = $link[$field] ?? null;
            if (($link['state'] ?? 'active') !== 'active' || !is_int($id) || $id < 1) {
                continue;
            }
            $readId = $kind === 'contract' ? 'id' : $field;
            $record = ($this->readSource)($tool, [$readId => $id], $uid)[$kind] ?? null;
            if ($record === null) {
                continue;
            }
            $item = $link + [$kind => $record];
            if ($kind === 'contract') {
                $item['documents'] = self::section(($this->readSource)('contractcheck_list_documents', ['contractId' => $id], $uid));
            }
            $items[] = $item;
        }
        $result['items'] = $items;
        return self::section($result);
    }

    private static function section(?array $data): array {
        return $data === null ? ['status' => 'unavailable'] : ['status' => 'available'] + $data;
    }
}
