<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\Reading;

use OCP\IURLGenerator;

final class ProjectPendingWork {
    private const PROJECT = 'projectcheck_read_project';
    private const LINK = 'budgetcheck_read_project_workspace_link';
    private const DOCUMENTS = 'budgetcheck_list_economic_documents';
    private const DOCUMENT = 'budgetcheck_read_economic_document';
    private const CASH_OUTLOOK = 'budgetcheck_read_treasury_cash_outlook';

    public function __construct(private CheckSourceReader $reader, private IURLGenerator $urls) {}

    public function read(array $args, string $uid, ?int $expectedCustomerId = null): array {
        $scope = ['projectId' => $args['projectId']];
        $project = $this->reader->readAllowed(self::PROJECT, $scope, $uid)['project'] ?? null;
        if (($project['id'] ?? null) !== $scope['projectId']
            || ($expectedCustomerId !== null && ($project['customer']['id'] ?? null) !== $expectedCustomerId)) {
            return $scope + ['sources' => [
                'project' => ['tool' => self::PROJECT, 'status' => 'unavailable'],
                'workspaceLink' => ['tool' => self::LINK, 'status' => 'not_checked'],
                'economicDocuments' => ['tool' => self::DOCUMENTS, 'status' => 'not_checked'],
                'expectedReceipts' => ['tool' => self::CASH_OUTLOOK, 'status' => 'not_checked'],
            ]];
        }
        $record = array_intersect_key($project, array_flip(['id', 'name', 'status', 'projectType', 'commercialPrice', 'endDate', 'customer', 'url']));
        $record += ['url' => $this->urls->linkToRouteAbsolute('projectcheck.project.show', ['id' => $project['id']])];
        $sources = [
            'project' => ['tool' => self::PROJECT, 'status' => 'available', 'record' => $record,
                'reason' => ($project['commercialPrice']['status'] ?? null) === 'unknown' && isset($project['customer']['id'])
                    ? 'commercial_price_unknown' : null,
                'commercialPriceCoverage' => isset($project['commercialPrice']) ? 'available' : 'unavailable'],
            'workspaceLink' => ['tool' => self::LINK, 'status' => 'unavailable'],
            'economicDocuments' => ['tool' => self::DOCUMENTS, 'status' => 'not_checked'],
            'expectedReceipts' => ['tool' => self::CASH_OUTLOOK, 'status' => 'not_checked'],
        ];
        $lookup = $this->reader->readAllowed(self::LINK, $scope, $uid);
        if ($lookup === null) {
            return $scope + ['sources' => $sources];
        }
        $link = $lookup['link'] ?? null;
        $workspaceId = $link['workspaceId'] ?? null;
        if (($link['projectId'] ?? null) !== $scope['projectId'] || !is_int($workspaceId) || $workspaceId < 1) {
            // BudgetCheck deliberately returns the same response for absent and hidden links.
            $sources['workspaceLink']['status'] = 'not_visible_or_missing';
            return $scope + ['sources' => $sources];
        }
        $sources['workspaceLink'] = ['tool' => self::LINK, 'status' => 'available', 'record' => [
            'id' => $link['id'], 'projectId' => $scope['projectId'], 'workspaceId' => $workspaceId,
            'url' => $this->urls->linkToRouteAbsolute('budgetcheck.page.dashboard', ['workspaceId' => $workspaceId]),
        ]];
        $sources['economicDocuments'] = $this->documents($workspaceId, $args, $uid);
        $sources['expectedReceipts'] = $this->expectedReceipts($workspaceId, $args, $uid);
        return $scope + ['sources' => $sources];
    }

    private function expectedReceipts(int $workspaceId, array $args, string $uid): array {
        $scope = ['workspaceId' => $workspaceId];
        $page = $this->reader->readAllowed(self::CASH_OUTLOOK, $scope + [
            'afterId' => $args['receiptsAfterId'] ?? 0, 'limit' => $args['receiptsLimit'] ?? 5,
        ], $uid);
        if (($page['workspaceId'] ?? null) !== $workspaceId) {
            return ['tool' => self::CASH_OUTLOOK, 'status' => 'unavailable'];
        }
        $items = [];
        $url = $this->urls->linkToRouteAbsolute('budgetcheck.page.treasury', $scope);
        foreach ($page['items'] as $row) {
            if ($row['workspaceId'] !== $workspaceId || $row['direction'] !== 'inflow' || $row['state'] !== 'open') {
                continue;
            }
            $items[] = array_intersect_key($row, array_flip([
                'id', 'accountId', 'accountName', 'concept', 'amountMinor', 'currencyCode', 'currencyDecimals',
                'direction', 'state', 'expectedDate', 'dueState', 'matchingEventReviewRequired',
            ])) + [
                'recordUrl' => $this->urls->linkToRouteAbsolute('budgetcheck.future_cash_commitment.read', $scope + ['commitmentId' => $row['id']]),
                'url' => $url,
            ];
        }
        // The native page can contain outgoing commitments. Keep its cursor even when none of its rows is a receipt.
        return [
            'tool' => self::CASH_OUTLOOK, 'status' => 'available', 'workspaceId' => $workspaceId,
            'items' => $items, 'nextAfterId' => $page['nextAfterId'], 'hasMore' => $page['hasMore'],
        ];
    }

    private function documents(int $workspaceId, array $args, string $uid): array {
        $scope = ['workspaceId' => $workspaceId];
        $page = $this->reader->readAllowed(self::DOCUMENTS, $scope + [
            'afterId' => $args['documentsAfterId'] ?? 0, 'limit' => $args['documentsLimit'] ?? 5,
        ], $uid);
        if ($page === null) {
            return ['tool' => self::DOCUMENTS, 'status' => 'unavailable'];
        }
        $items = [];
        $partial = false;
        foreach ($page['items'] as $row) {
            $target = $scope + ['documentId' => $row['id']];
            $document = $this->reader->readAllowed(self::DOCUMENT, $target, $uid)['document'] ?? null;
            if (($document['id'] ?? null) !== $row['id']) {
                $partial = true;
                continue;
            }
            $reasons = self::documentReasons($document);
            if ($reasons === []) {
                continue;
            }
            $items[] = array_intersect_key($document, array_flip([
                'id', 'direction', 'reference', 'dueDate', 'issueDate', 'currencyCode', 'currencyDecimals',
                'outstandingMinor', 'totalMinor', 'paidMinor',
            ])) + [
                'reasons' => $reasons,
                'recordUrl' => $this->urls->linkToRouteAbsolute('budgetcheck.economic_document.readDocument', $target),
                'url' => $this->urls->linkToRouteAbsolute('budgetcheck.page.economicDocuments', $scope),
            ];
        }
        return [
            'tool' => self::DOCUMENTS, 'detailTool' => self::DOCUMENT,
            'status' => $partial ? 'partial' : 'available', 'workspaceId' => $workspaceId,
            'detailStatus' => $partial ? 'not_visible_or_unavailable' : 'available',
            'items' => $items, 'nextAfterId' => $page['nextAfterId'],
        ];
    }

    private static function documentReasons(array $document): array {
        $reasons = [];
        $direction = $document['direction'] ?? null;
        if (is_int($document['outstandingMinor'] ?? null) && $document['outstandingMinor'] > 0) {
            $reason = match ($direction) {
                'income' => 'collection_pending',
                'expense' => 'payment_pending',
                default => 'document_amount_outstanding',
            };
            $reasons[] = $reason;
        }
        if ($direction === 'expense' && ($document['expenseReferences'] ?? null) === []) {
            $reasons[] = 'no_visible_expense_allocation';
        }
        return $reasons;
    }
}
