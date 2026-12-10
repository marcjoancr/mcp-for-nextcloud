<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;

/** Bounded diagnostics over exact source records and the current actor's tool selection. */
final class WorkspaceIntegrity {
    public function __construct(private CheckSourceReader $source, private BudgetCheckNativeServices $native) {}

    public function read(array $args, string $uid): array {
        $scope = ['workspaceId' => $args['workspaceId']];
        $workspace = $this->source->read('budgetcheck_read_workspace', $scope, $uid)['workspace'] ?? null;
        if ($workspace === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        $documents = $this->source->read('budgetcheck_list_economic_documents', $scope + [
            'afterId' => $args['documentsAfterId'] ?? 0,
            'limit' => $args['limit'] ?? 25,
        ], $uid);
        $sections = [
            'economicDocuments' => $documents === null ? ['status' => 'unavailable'] : self::documentPage($documents),
            'nativeCapabilities' => [
                'economicDocuments' => $this->native->economicDocumentStatus(),
                'statementReconciliation' => $this->native->statementStatus(),
                'procurementReceiptLinks' => $this->native->procurementLinkStatus(),
                'projectWorkspaceLinks' => $this->native->projectWorkspaceLinkStatus(),
            ],
        ];

        if (isset($args['documentId'])) {
            $document = $this->source->read('budgetcheck_read_economic_document', $scope + [
                'documentId' => $args['documentId'], 'includeSourceFile' => true,
            ], $uid)['document'] ?? null;
            $sections['original'] = self::original($document, $args['expectedOriginalEtag'] ?? null);
        }
        if (isset($args['accountId'])) {
            $account = $this->source->read('budgetcheck_read_treasury_account',
                $scope + ['accountId' => $args['accountId']], $uid)['account'] ?? null;
            $sections['treasury'] = $account === null ? ['status' => 'unavailable'] : [
                'status' => 'available', 'accountId' => $account['id'], 'currencyCode' => $account['currencyCode'],
                'reconciliation' => $account['reconciliation'],
            ];
        }
        if ($workspace['type'] === 'project') {
            $project = $this->source->read('budgetcheck_read_workspace_project_link', $scope, $uid);
            $sections['projectRelationship'] = match (true) {
                $project === null => ['status' => 'unavailable'],
                $project['link'] === null => ['status' => 'no_visible_relationship'],
                default => ['status' => 'visible', 'linkId' => $project['link']['id'], 'projectId' => $project['link']['projectId']],
            };
        }
        return $scope + ['asOfUtc' => gmdate(DATE_ATOM), 'sections' => $sections];
    }

    private static function documentPage(array $page): array {
        $reviews = [];
        $groups = [];
        foreach ($page['items'] as $document) {
            if ($document['duplicateOfDocumentId'] !== null) {
                // Report the authorized document and avoid assuming its original is currently readable.
                $reviews[] = ['documentId' => $document['id'], 'reason' => 'recorded_duplicate_review'];
            }
            if ($document['reference'] === null || $document['reference'] === '') {
                continue;
            }
            $key = json_encode([
                $document['direction'], $document['currencyCode'], $document['counterpartyPayeeId'], $document['reference'],
            ], JSON_THROW_ON_ERROR);
            $groups[$key][] = $document['id'];
        }
        return [
            'status' => 'available',
            'coverage' => 'visible_source_page_only',
            'examinedCount' => count($page['items']),
            'nextAfterId' => $page['nextAfterId'],
            'recordedReviews' => $reviews,
            'candidateGroups' => array_values(array_filter($groups, static fn (array $ids): bool => count($ids) > 1)),
        ];
    }

    private static function original(?array $document, ?string $expectedEtag): array {
        if ($document === null) {
            return ['status' => 'unavailable'];
        }
        if (!array_key_exists('sourceFile', $document)) {
            return ['status' => 'no_visible_original_reference'];
        }
        $file = $document['sourceFile'];
        if ($file === null) {
            return ['status' => 'original_missing_or_outside_scope'];
        }
        $state = 'visible';
        if ($expectedEtag !== null && is_string($file['etag'] ?? null)) {
            $state = hash_equals($expectedEtag, $file['etag']) ? 'matches_supplied_etag' : 'differs_from_supplied_etag';
        }
        return ['status' => $state, 'documentId' => $document['id'], 'fileId' => $file['fileId']];
    }
}
