<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

/** Makes the generated line identity and both allocation capacities clear before confirmation. */
final class EconomicDocumentIntakeAllocationPlanRenderer {
    public function render(array $plan): ?string {
        $preview = $plan['preview'] ?? [];
        $document = $preview['document'] ?? [];
        $allocation = $preview['allocation'] ?? [];
        $position = $allocation['linePosition'] ?? null;
        $lines = $document['lines'] ?? [];
        if (!is_int($position) || $position < 1 || !isset($lines[$position - 1])
            || !isset($document['counterpartyName'], $document['direction'], $document['totalMinor'], $allocation['amountMinor'])) {
            return null;
        }
        $line = $lines[$position - 1];
        $parts = [
            PlanText::inline((string)$document['direction']) . ' document · ' . PlanText::quoted((string)$document['counterpartyName']),
            'Total · ' . (int)$document['totalMinor'] . ' minor units',
            'Existing Files original · ' . PlanText::quoted((string)($plan['sourceFile']['name'] ?? ''))
                . ' · file ' . (int)($plan['sourceFile']['id'] ?? $document['sourceFileId'] ?? 0)
                . ' · ETag ' . PlanText::inline((string)($plan['sourceFile']['etag'] ?? $preview['sourceFileEtag'] ?? '')),
            'Submitted line ' . $position . ' · ' . PlanText::quoted((string)$line['description'])
                . ' · ' . (int)$line['totalMinor'] . ' minor units',
            'Existing booked expense · workspace ' . (int)$allocation['expenseWorkspaceId']
                . ', transaction ' . (int)$allocation['transactionId'],
            'Existing split/share · ' . (int)$allocation['splitId'] . '/' . (int)$allocation['splitAllocationId'],
            'Reference amount · ' . (int)$allocation['amountMinor'] . ' minor units',
            'Remaining before → after · document line ' . (int)$preview['remainingLineMinor'] . ' → '
                . ((int)$preview['remainingLineMinor'] - (int)$allocation['amountMinor']) . ', split share '
                . (int)$preview['remainingShareMinor'] . ' → ' . ((int)$preview['remainingShareMinor'] - (int)$allocation['amountMinor']) . ' minor units',
            'The document and reference commit together. No expense transaction or cash movement is created.',
        ];
        if (isset($preview['duplicateDocumentId'])) {
            $parts[] = 'Keep alongside document ' . (int)$preview['duplicateDocumentId']
                . ' · ' . PlanText::quoted((string)($preview['duplicateReason'] ?? ''));
        } elseif (!empty($preview['possibleDuplicates'])) {
            $parts[] = 'Possible duplicates · ' . implode(', ', array_map('intval', array_column($preview['possibleDuplicates'], 'id')));
        }
        return implode("\n\n", $parts);
    }
}
