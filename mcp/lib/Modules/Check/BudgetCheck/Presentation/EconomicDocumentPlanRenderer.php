<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class EconomicDocumentPlanRenderer {
    public function counterparty(array $plan): ?string {
        if (!isset($plan['workspaceId'], $plan['name'])) {
            return null;
        }
        return 'Counterparty · ' . PlanText::quoted($plan['name']) . ' · workspace ' . (int)$plan['workspaceId'];
    }

    public function document(array $plan): ?string {
        $document = $plan['preview']['document'] ?? [];
        if (!isset($document['counterpartyName'], $document['direction'], $document['totalMinor'], $document['lines'])) {
            return null;
        }
        $lines = [PlanText::inline($document['direction']) . ' · ' . PlanText::quoted($document['counterpartyName']),
            'Document total · ' . (int)$document['totalMinor'] . ' minor units'];
        if (isset($document['reference'])) {
            $lines[] = 'Reference · ' . PlanText::quoted($document['reference']);
        }
        foreach ($document['lines'] as $line) {
            $lines[] = PlanText::quoted($line['description']) . ' · ' . (int)$line['totalMinor'] . ' minor units';
        }
        if (isset($plan['duplicateDocumentId'], $plan['duplicateReason'])) {
            $lines[] = 'Keep alongside document ' . (int)$plan['duplicateDocumentId'] . ' · ' . PlanText::quoted($plan['duplicateReason']);
        } elseif (!empty($plan['preview']['possibleDuplicates'])) {
            $lines[] = 'Possible duplicates · ' . implode(', ', array_map('intval', array_column($plan['preview']['possibleDuplicates'], 'id')));
        }
        return implode("\n\n", $lines);
    }

    public function payment(array $plan): ?string {
        $preview = $plan['preview'] ?? [];
        $payment = $preview['payment'] ?? [];
        if (!isset($preview['documentId'], $payment['amountMinor'], $preview['outstandingBeforeMinor'], $preview['outstandingAfterMinor'])) {
            return null;
        }
        return implode("\n\n", [
            'Document ' . (int)$preview['documentId'] . ' · payment ' . (int)$payment['amountMinor'] . ' minor units',
            isset($payment['paidOn']) ? 'Effective date · ' . PlanText::inline($payment['paidOn']) : 'Effective payment date unknown',
            'Outstanding · ' . (int)$preview['outstandingBeforeMinor'] . ' → ' . (int)$preview['outstandingAfterMinor'] . ' minor units',
        ]);
    }

    public function voidPayment(array $plan): ?string {
        if (!isset($plan['documentId'], $plan['payment']['id'], $plan['outstandingBeforeMinor'], $plan['outstandingAfterMinor'], $plan['currencyCode'])) {
            return null;
        }
        return implode("\n\n", [
            'Document ' . (int)$plan['documentId'] . ' · void payment ' . (int)$plan['payment']['id'],
            'Reason · ' . PlanText::quoted($plan['reason']),
            'Outstanding · ' . (int)$plan['outstandingBeforeMinor'] . ' → ' . (int)$plan['outstandingAfterMinor']
                . ' minor units · ' . PlanText::inline($plan['currencyCode']),
            'Existing Treasury events and ledger entries are preserved.',
        ]);
    }

    public function allocation(array $plan): ?string {
        $preview = $plan['preview'] ?? [];
        $allocation = $preview['allocation'] ?? [];
        if (!isset($preview['documentId'], $allocation['lineId'], $allocation['transactionId'], $allocation['amountMinor'])) {
            return null;
        }
        return 'Allocate ' . (int)$allocation['amountMinor'] . ' minor units from document ' . (int)$preview['documentId']
            . ', line ' . (int)$allocation['lineId'] . ', to the reviewed share of transaction ' . (int)$allocation['transactionId'] . '.';
    }
}
