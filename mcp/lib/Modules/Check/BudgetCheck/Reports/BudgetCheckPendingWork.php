<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

use Closure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\AnnualPlans\BudgetCheckAnnualPlans;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\InternalDebtOperations;
use OCA\Mcp\Modules\Check\BudgetCheck\Documents\BudgetCheckEconomicDocuments;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptLinks;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/**
 * Same-owner pending-work view. Native sources keep independent cursors and
 * coverage; pages and amounts from different sources are never merged.
 */
final class BudgetCheckPendingWork {
    /** @param Closure(array,string):bool $grant */
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private InternalDebtOperations $debts,
        private BudgetCheckEconomicDocuments $documents,
        private BudgetCheckReader $reader,
        private BudgetCheckReceiptLinks $receipts,
        private BudgetCheckAnnualPlans $annualPlans,
        private Closure $grant,
    ) {}

    public function read(array $args, string $uid): array {
        $cutoff = \DateTimeImmutable::createFromFormat('!Y-m-d', $args['throughDate'], new \DateTimeZone('UTC'));
        if ($cutoff === false || $cutoff->format('Y-m-d') !== $args['throughDate'] || (int)$cutoff->format('Y') < 1) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM-DD civil cutoff.');
        }
        $workspaceId = (int)$args['workspaceId'];
        $workspace = $this->access->workspace($workspaceId, $uid);
        $debtStatus = $this->native->partnerBalanceStatus();
        $debtPage = null;
        if ($debtStatus === 'available') {
            $debtArgs = [
                'workspaceId' => $workspaceId,
                'throughDate' => $args['throughDate'],
                'afterId' => $args['debtAfterId'] ?? 0,
                'limit' => $args['debtLimit'] ?? 30,
            ];
            foreach (['participantId', 'counterpartyId'] as $field) {
                if (isset($args[$field])) {
                    $debtArgs[$field] = $args[$field];
                }
            }
            $debtPage = $this->debts->balanceAsOf($debtArgs, $uid);
        }

        $documentPage = $this->documentFollowup($workspaceId, $workspace, $args, $uid);
        $transactionPage = $this->transactionFollowup($workspaceId, $args, $uid);
        $annualPlanPage = $this->annualPlanFollowup($workspaceId, $args, $uid);

        return [
            'workspaceId' => $workspaceId,
            'workspaceCurrency' => [
                'currencyCode' => $workspace['currencyCode'] ?? null,
                'currencyDecimals' => $workspace['currencyDecimals'] ?? null,
            ],
            'filters' => [
                'throughDate' => $args['throughDate'],
                'participantId' => $args['participantId'] ?? $uid,
                'counterpartyId' => $args['counterpartyId'] ?? null,
                'debtAfterId' => $args['debtAfterId'] ?? 0,
                'debtLimit' => $args['debtLimit'] ?? 30,
                'documentsAfterId' => $args['documentsAfterId'] ?? 0,
                'documentsLimit' => min(20, (int)($args['documentsLimit'] ?? 20)),
                'transactionFrom' => $args['transactionFrom'] ?? null,
                'transactionTo' => $args['transactionTo'] ?? null,
                'transactionOffset' => $args['transactionOffset'] ?? 0,
                'transactionLimit' => min(20, (int)($args['transactionLimit'] ?? 20)),
                'annualPlanCalendarYear' => $args['annualPlanCalendarYear'] ?? null,
                'annualPlanAfterId' => $args['annualPlanAfterId'] ?? 0,
                'annualPlanLimit' => min(20, (int)($args['annualPlanLimit'] ?? 20)),
            ],
            'asOf' => [
                'generatedAtUtc' => gmdate(DATE_ATOM),
                'debtBalancesThroughDate' => $args['throughDate'],
                'economicDocuments' => 'current native records; no historical as-of query is available',
                'transactions' => isset($args['transactionFrom'], $args['transactionTo']) ? 'current native ledger rows in the requested booking-date period' : null,
                'annualPlans' => isset($args['annualPlanCalendarYear']) ? 'current revision for the requested calendar year' : null,
            ],
            'sources' => [
                'partnerBalances' => [
                    'status' => $debtStatus,
                    'page' => $debtPage,
                    'hasMore' => $debtPage === null ? null : ($debtPage['nextAfterId'] ?? null) !== null,
                ],
                'economicDocumentsWithoutVisibleExpenseAllocation' => $documentPage['allocation'],
                'economicDocumentsWithOutstandingAmount' => $documentPage['outstanding'],
                'transactionFollowup' => $transactionPage,
                'annualPlansWithUnknownPrice' => $annualPlanPage,
            ],
            'totalsComplete' => false,
            'totalsNote' => 'Pages are independent and may be incomplete; currency totals are available only in the native debt result when its coverage is complete. Transaction and annual-plan amounts are not combined.',
        ];
    }

    private function documentFollowup(int $workspaceId, array $workspace, array $args, string $uid): array {
        $status = $this->native->economicDocumentStatus();
        $pageResult = ['status' => $status, 'coverage' => $status, 'items' => [], 'scanned' => 0, 'nextAfterId' => null];
        if ($status !== 'available') {
            return ['allocation' => $pageResult, 'outstanding' => $pageResult];
        }
        if (($workspace['role'] ?? null) !== 'manager') {
            $pageResult['status'] = 'not_authorized';
            $pageResult['coverage'] = 'not_authorized';
            $pageResult['reason'] = 'Economic document listings require BudgetCheck manager access.';
            return ['allocation' => $pageResult, 'outstanding' => $pageResult];
        }
        $page = $this->documents->list([
            'workspaceId' => $workspaceId,
            'afterId' => $args['documentsAfterId'] ?? 0,
            'limit' => min(20, (int)($args['documentsLimit'] ?? 20)),
        ], $uid);
        $pageResult['scanned'] = count($page['items']);
        $pageResult['nextAfterId'] = $page['nextAfterId'];
        $pageResult['coverage'] = $page['nextAfterId'] === null ? 'page_complete' : 'page_incomplete';
        $allocations = $pageResult + ['allocationVisibility' => 'only references visible under the actor current access to linked workspaces'];
        $outstanding = $pageResult + [
            'balanceSemantics' => 'remaining document amount after recorded documentary payments; cash timing and account coverage are separate',
        ];
        foreach ($page['items'] as $listed) {
            $document = $this->documents->read(['workspaceId' => $workspaceId, 'documentId' => $listed['id']], $uid)['document'];
            $source = [
                'source' => ['kind' => 'economic_document', 'id' => $listed['id'], 'workspaceId' => $workspaceId],
                'reference' => $listed['reference'], 'counterparty' => $listed['counterpartyName'] ?? null,
                'currencyCode' => $listed['currencyCode'], 'currencyDecimals' => $listed['currencyDecimals'],
                'dueDate' => $listed['dueDate'], 'issueDate' => $listed['issueDate'],
            ];
            $isExpense = $listed['direction'] === 'expense';
            if ($isExpense && ($document['expenseReferences'] ?? []) === []) {
                $allocations['items'][] = $source + [
                    'reason' => 'no_visible_expense_allocation_reference', 'state' => 'review',
                    'amountMinor' => $listed['totalMinor'], 'requiresPermissionCheck' => true,
                ];
            }
            if (is_int($document['outstandingMinor'] ?? null) && $document['outstandingMinor'] > 0) {
                $outstanding['items'][] = $source + [
                    'reason' => $isExpense ? 'documentary_payment_pending' : 'documentary_collection_pending',
                    'state' => 'outstanding', 'outstandingMinor' => $document['outstandingMinor'],
                    'totalMinor' => $document['totalMinor'], 'paidMinor' => $document['paidMinor'],
                    'responsibleId' => $isExpense ? $document['payerId'] : null,
                    'collectorPayeeId' => $isExpense ? null : $document['collectorPayeeId'],
                ];
            }
        }
        return ['allocation' => $allocations, 'outstanding' => $outstanding];
    }

    private function transactionFollowup(int $workspaceId, array $args, string $uid): array {
        $from = $args['transactionFrom'] ?? null;
        $to = $args['transactionTo'] ?? null;
        if ($from === null && $to === null) {
            return ['status' => 'not_requested', 'coverage' => 'not_requested', 'items' => []];
        }
        if (!is_string($from) || !is_string($to)) {
            throw new \InvalidArgumentException('Provide both transactionFrom and transactionTo.');
        }
        $limit = min(20, (int)($args['transactionLimit'] ?? 20));
        $offset = (int)($args['transactionOffset'] ?? 0);
        $page = $this->reader->listTransactions([
            'workspaceId' => $workspaceId, 'from' => $from, 'to' => $to,
            'offset' => $offset, 'limit' => $limit,
        ], $uid);
        $transactions = $page['transactions'];
        $filesAllowed = ($this->grant)([
            'grantAllOf' => ['files' => ['read']],
            'name' => 'budgetcheck_read_pending_work', 'module' => 'budgetcheck',
            'app' => 'budgetcheck', 'operation' => 'read',
        ], $uid);
        $visibleReceipts = [];
        if ($filesAllowed) {
            try {
                $visibleReceipts = $this->receipts->readVisible(
                    $workspaceId,
                    array_map(static fn (array $row): int => (int)$row['id'], $transactions),
                    $uid,
                );
            } catch (ToolFailure $failure) {
                if ($failure->getMessage() !== ToolFailure::FORBIDDEN) {
                    throw $failure;
                }
                $filesAllowed = false;
            }
        }
        $items = [];
        foreach ($transactions as $transaction) {
            $id = (int)$transaction['id'];
            $visibleCount = count($visibleReceipts[$id] ?? []);
            $hasPlanningField = is_bool($transaction['isPlanned'] ?? null);
            $isPlanned = $hasPlanningField ? (bool)$transaction['isPlanned'] : null;
            $receiptState = !$filesAllowed ? 'not_authorized'
                : ($visibleCount > 0 ? 'present_visible' : 'unknown_no_visible_receipt');
            $items[] = [
                'source' => ['kind' => 'transaction', 'id' => $id, 'workspaceId' => $workspaceId],
                'bookingDate' => $transaction['bookingDate'], 'title' => $transaction['title'],
                'amount' => $transaction['amount'] ?? null, 'amountState' => isset($transaction['amount']) ? 'native_value' : 'unknown',
                'isPlanned' => $isPlanned,
                'ledgerState' => !$hasPlanningField ? 'unknown' : ($isPlanned ? 'planned' : 'booked'),
                'receiptVisibility' => $receiptState,
                'visibleReceiptCount' => $filesAllowed ? $visibleCount : null,
                'receiptReason' => $receiptState === 'unknown_no_visible_receipt'
                    ? 'A missing receipt cannot be distinguished from an attachment hidden by current Files access.' : null,
            ];
        }
        $total = (int)$page['total'];
        $nextOffset = $offset + count($transactions);
        $hasMore = $nextOffset < $total;
        $coverage = $total === 0 ? 'no_records_for_period'
            : (($transactions === [] && $offset >= $total) ? 'offset_past_end'
                : ($hasMore ? 'page_incomplete' : 'page_complete'));
        return [
            'status' => 'available',
            'coverage' => $coverage,
            'period' => $page['window'], 'currencyCode' => $this->access->workspace($workspaceId, $uid)['currencyCode'] ?? null,
            'filesPermission' => $filesAllowed ? 'granted_visibility_still_limited' : 'not_authorized',
            'receiptAbsenceDetermination' => 'unsupported; native attachment reads hide inaccessible Files references',
            'pagination' => 'offset, ordered by native booking date and transaction id; concurrent writes can shift later pages',
            'ledgerStateSemantics' => 'booked means a non-planned ledger row; it does not assert cash was paid',
            'currentMatchCount' => $total, 'offset' => $offset, 'limit' => $limit,
            'nextOffset' => $hasMore ? $nextOffset : null, 'hasMore' => $hasMore, 'items' => $items,
        ];
    }

    private function annualPlanFollowup(int $workspaceId, array $args, string $uid): array {
        if (!isset($args['annualPlanCalendarYear'])) {
            return ['status' => 'not_requested', 'coverage' => 'not_requested', 'items' => []];
        }
        $status = $this->native->annualPlanStatus();
        if ($status !== 'available') {
            return ['status' => $status, 'coverage' => $status, 'items' => []];
        }
        $limit = min(20, (int)($args['annualPlanLimit'] ?? 20));
        $page = $this->annualPlans->list([
            'workspaceId' => $workspaceId, 'calendarYear' => $args['annualPlanCalendarYear'],
            'afterId' => $args['annualPlanAfterId'] ?? 0, 'limit' => $limit,
        ], $uid);
        $items = [];
        foreach ($page['items'] as $plan) {
            if (!array_key_exists('knownAnnualPriceMinor', $plan) || $plan['knownAnnualPriceMinor'] !== null) {
                continue;
            }
            $items[] = [
                'source' => ['kind' => 'annual_plan', 'id' => $plan['id'], 'workspaceId' => $workspaceId],
                'reason' => 'annual_price_unknown', 'state' => 'unknown',
                'title' => $plan['title'], 'calendarYear' => $plan['calendarYear'],
                'payerId' => $plan['payerId'], 'knownAnnualPriceMinor' => null,
                'currencyCode' => $plan['currencyCode'], 'currencyDecimals' => $plan['currencyDecimals'],
                'months' => $plan['months'],
            ];
        }
        return [
            'status' => 'available',
            'coverage' => $page['nextAfterId'] === null ? 'page_complete' : 'page_incomplete',
            'calendarYear' => $args['annualPlanCalendarYear'], 'scanned' => count($page['items']),
            'unknownAmountCount' => count($items), 'nextAfterId' => $page['nextAfterId'], 'items' => $items,
            'amountSemantics' => 'knownAnnualPriceMinor null means unknown; zero is a known zero; monthly reserves remain separate and are not annual price evidence',
        ];
    }
}
