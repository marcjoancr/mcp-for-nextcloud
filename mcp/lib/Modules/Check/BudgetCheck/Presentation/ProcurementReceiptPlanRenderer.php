<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ProcurementReceiptPlanRenderer {
    public static function render(string $tool, array $plan): string {
        $target = $plan['target'] ?? [];
        if ($tool === 'budgetcheck_detach_procurement_receipt') {
            return implode("\n", ['Detach the procurement relation #' . (int)($target['linkId'] ?? 0),
                'Reason · ' . PlanText::quoted($plan['reason'] ?? ''), 'The invoice, booked expense and stock receipt are preserved.']);
        }
        $before = $plan['before'] ?? [];
        return implode("\n", [
            'Link order sheet #' . (int)($target['orderSheetId'] ?? 0) . ' and stock receipt #' . (int)($target['movementId'] ?? 0),
            'BudgetCheck document #' . (int)($target['documentId'] ?? 0) . ' · line #' . (int)($target['lineId'] ?? 0),
            'Existing expense allocation #' . (int)($target['allocationId'] ?? 0) . ' · ' . (int)($before['amountMinor'] ?? 0)
                . ' minor units ' . PlanText::inline($before['currencyCode'] ?? ''),
            'Inventory receipt quantity · ' . (int)($before['qty'] ?? 0) . ' storage units',
            'This records the relationship between the existing records.',
        ]);
    }
}
