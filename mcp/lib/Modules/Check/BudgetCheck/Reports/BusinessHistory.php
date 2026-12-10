<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;

final class BusinessHistory {
    public function __construct(private CheckSourceReader $source) {}

    public function read(array $args, string $uid): array {
        $scope = ['workspaceId' => $args['workspaceId']];
        $cursor = $args['afterId'] ?? 0;
        $limit = $args['limit'] ?? 25;
        if ($args['kind'] === 'internal_debt') {
            $read = $this->source->read('budgetcheck_read_internal_debt', $scope + [
                'debtId' => $args['objectId'], 'afterId' => $cursor, 'limit' => $limit,
            ], $uid);
            if ($read === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $debt = $read['debt'];
            $result = [
                'source' => 'budgetcheck_internal_debt',
                'currencyCode' => $debt['currency'],
                'record' => array_intersect_key($debt, array_flip([
                    'id', 'status', 'incurredOn', 'createdBy', 'createdAt', 'cancelledBy', 'cancelledAt', 'cancelReason', 'url',
                ])),
                'items' => $read['settlements'],
                'nextAfterId' => $read['nextAfterId'],
            ];
        } else {
            $read = $this->source->read('budgetcheck_read_economic_document', $scope + [
                'documentId' => $args['objectId'], 'paymentsAfterId' => $cursor, 'paymentsLimit' => $limit,
            ], $uid);
            if ($read === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $document = $read['document'];
            $result = [
                'source' => 'budgetcheck_document_payments',
                'currencyCode' => $document['currencyCode'],
                'record' => array_intersect_key($document, array_flip(['id', 'direction', 'reference', 'issueDate'])),
                'items' => $read['paymentsPage']['items'],
                'nextAfterId' => $read['paymentsPage']['nextAfterId'],
            ];
        }

        return $scope + $result + ['asOfUtc' => gmdate(DATE_ATOM), 'order' => 'native_item_id_ascending'];
    }
}
