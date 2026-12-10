<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;

final class LinkedProjectPeriod {
    /** @param Closure(array, string):array $projectTime */
    public function __construct(
        private BudgetCheckProjectWorkspaceLinks $links,
        private BudgetCheckReader $ledger,
        private Closure $projectTime,
        private ProjectDocumentEvidence $documentEvidence,
        private ?ProjectMarginReview $marginReview = null,
    ) {}

    public function read(array $args, array $budget, array $project, string $uid): array {
        $link = $this->assertLink($args, $uid);
        $period = $budget['window'];
        $limit = (int)($args['detailLimit'] ?? 20);
        $ledgerOffset = (int)($args['ledgerOffset'] ?? 0);
        $timeOffset = (int)($args['timeOffset'] ?? 0);
        $ledger = $this->ledger->listTransactions($period + [
            'workspaceId' => $args['workspaceId'], 'limit' => $limit, 'offset' => $ledgerOffset, 'isPlanned' => false,
        ], $uid);
        $moreLedger = $ledgerOffset + count($ledger['transactions']) < $ledger['total'];
        $nextLedger = $moreLedger && $ledgerOffset + $limit <= 10000 ? $ledgerOffset + $limit : null;
        $hours = $this->time($args['projectId'], $period, $uid, $limit, $timeOffset);
        $documents = ($args['includeDocumentEvidence'] ?? false) === true
            ? $this->documentEvidence->read($args, $period, $limit, $uid)
            : null;
        $review = $this->marginReview?->current($link, $budget, $uid) ?? ['status' => 'native_companion_required'];
        $confirmed = $review['status'] === 'confirmed';
        $current = $this->assertLink($args, $uid);
        if ($current['id'] !== $link['id'] || $current['revision'] !== $link['revision']) {
            throw new ToolFailure('The project relationship changed during this read. Refresh the linked report.');
        }
        $booked = ProjectPeriodResult::read($budget['totals'], $budget['workspace']['currencyCode'], $ledger['total']);
        $margin = $confirmed ? [
            'minor' => $review['assessment']['marginMinor'],
            'currency' => $review['assessment']['currencyCode'],
        ] : null;
        if ($confirmed) {
            $booked['confirmedMargin'] = $margin;
            $booked['missingMarginEvidence'] = [];
        }
        return [
            'relationship' => $current,
            'window' => $period,
            'asOfUtc' => gmdate(DATE_ATOM),
            'currencyCode' => $budget['workspace']['currencyCode'],
            'commercialPrice' => $project['project']['commercialPrice'] ?? null,
            'bookedLedger' => [
                'items' => $ledger['transactions'],
                'workspaceId' => $args['workspaceId'],
                'offset' => $ledgerOffset, 'limit' => $limit, 'nextOffset' => $nextLedger,
                'moreSourceRows' => $moreLedger, 'scanLimitReached' => $moreLedger && $nextLedger === null,
                'nativeMatchCount' => $ledger['total'],
                'readTool' => 'budgetcheck_read_transaction',
            ],
            'bookedWorkspaceResult' => $booked,
            'recordedTeamHours' => $hours,
            'coverage' => [
                'bookedIncomeAndExpenses' => 'native_ledger_rows',
                'teamHours' => $hours['status'],
                'costedHours' => $confirmed ? 'complete_from_reviewed_booked_expenses' : 'historical_internal_cost_and_currency_unverified',
                'periodCompleteness' => $confirmed ? 'completed_period_reviewed' : 'awaiting_complete_period_review',
                'contractedInvoicedAndPaid' => 'distinct_sources_without_project_amount_reconciliation',
                'pagination' => 'independent offset pages; concurrent record changes can shift later pages',
            ],
            'marginReview' => $review,
            'confirmedMargin' => $margin,
        ] + ($documents === null ? [] : ['documentEvidence' => $documents]);
    }

    private function assertLink(array $args, string $uid): array {
        $link = $this->links->readByProject(['projectId' => $args['projectId']], $uid)['link'] ?? null;
        if ($link === null || $link['workspaceId'] !== $args['workspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $link;
    }

    private function time(int $projectId, array $period, string $uid, int $limit, int $offset): array {
        try {
            $page = ($this->projectTime)($period + ['projectId' => $projectId, 'limit' => $limit, 'offset' => $offset], $uid);
        } catch (ToolFailure $failure) {
            if ($failure->getMessage() !== ToolFailure::FORBIDDEN) {
                throw $failure;
            }
            return ['status' => 'not_authorized', 'items' => [], 'nextOffset' => null];
        }
        return [
            'status' => 'visible_native_time_entries',
            'items' => $page['items'],
            'offset' => $offset, 'limit' => $limit, 'nextOffset' => $page['nextOffset'],
            'scanLimitReached' => $offset + $limit > 10000 && count($page['items']) === $limit,
            'projectId' => $projectId,
        ];
    }
}
