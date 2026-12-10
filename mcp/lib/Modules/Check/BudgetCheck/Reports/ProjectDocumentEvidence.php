<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;

final class ProjectDocumentEvidence {
    public function __construct(private CheckSourceReader $source) {}

    public function read(array $args, array $window, int $limit, string $uid): array {
        $scope = ['workspaceId' => $args['workspaceId']];
        $page = $this->source->read('budgetcheck_list_economic_documents', $scope + [
            'afterId' => $args['documentAfterId'] ?? 0,
            'limit' => $limit,
        ], $uid);
        if ($page === null) {
            return ['status' => 'unavailable'];
        }

        $items = [];
        foreach ($page['items'] as $document) {
            $issueDate = $document['issueDate'];
            if ($issueDate === null || ($issueDate >= $window['from'] && $issueDate <= $window['to'])) {
                $items[] = $document + ['issueDateCoverage' => $issueDate === null ? 'unknown' : 'in_period'];
            }
        }
        $result = [
            'status' => 'visible_workspace_documents',
            'items' => $items,
            'nextAfterId' => $page['nextAfterId'],
            'moreSourceRows' => $page['nextAfterId'] !== null,
            'sourceRowCountOnPage' => count($page['items']),
            'association' => 'workspace_document',
            'readTool' => 'budgetcheck_read_economic_document',
        ];
        if (isset($args['paymentDocumentId'])) {
            $detail = $this->source->read('budgetcheck_read_economic_document', $scope + [
                'documentId' => $args['paymentDocumentId'],
                'paymentsAfterId' => $args['paymentAfterId'] ?? 0,
                'paymentsLimit' => $limit,
            ], $uid);
            $result['documentaryPayments'] = self::paymentEvidence($detail, $window);
        }
        return $result;
    }

    private static function paymentEvidence(?array $detail, array $window): array {
        if ($detail === null) {
            return ['status' => 'unavailable'];
        }
        $items = [];
        $page = $detail['paymentsPage'];
        foreach ($page['items'] as $payment) {
            $date = $payment['paidOn'];
            if ($date === null || ($date >= $window['from'] && $date <= $window['to'])) {
                $items[] = $payment + ['paymentDateCoverage' => $date === null ? 'unknown' : 'in_period'];
            }
        }
        $document = $detail['document'];
        return [
            'status' => 'visible_documentary_payments',
            'documentId' => $document['id'],
            'documentDirection' => $document['direction'],
            'documentCurrencyCode' => $document['currencyCode'],
            'collectorName' => $document['collectorName'],
            'items' => $items,
            'nextAfterId' => $page['nextAfterId'],
            'sourceRowCountOnPage' => count($page['items']),
            'association' => 'recorded_document_payment',
        ];
    }
}
