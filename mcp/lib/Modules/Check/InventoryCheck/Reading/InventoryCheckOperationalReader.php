<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\InventoryCheck\Reading;

use OCA\Mcp\Modules\Check\InventoryCheck\Access\InventoryCheckAccess;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules;
use OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeServices;

/** Read-only InventoryCheck estimates, reservations and scoped lending records. */
final class InventoryCheckOperationalReader {
    private const MAX_LIMIT = 100;
    private const MAX_OFFSET = 10000;

    public function __construct(
        private InventoryCheckAccess $access,
        private InventoryCheckNativeServices $native,
        private InventoryCheckNativeRules $rules,
    ) {}

    public function replenishmentPlan(array $args, string $uid): array {
        $this->access->assertOfficeAccess($uid);
        $limit = $this->limit($args);
        $offset = $this->offset($args);
        $result = $this->native->lowStock()->list($uid, $limit, $offset);
        $items = [];
        foreach (is_array($result['data'] ?? null) ? $result['data'] : [] as $row) {
            if (!is_array($row) || !is_array($row['item'] ?? null)) {
                continue;
            }
            $item = $row['item'];
            $estimate = [
                'totalQty' => $this->displayQty($row['totalQty'] ?? null),
                'reorderLevel' => $this->displayQty($row['reorderLevel'] ?? null),
                'targetStock' => $this->displayQty($row['targetStock'] ?? null),
                'suggestedQty' => $this->displayQty($row['suggestedQty'] ?? null),
                'deficit' => $this->displayQty($row['deficit'] ?? null),
                'criticality' => $row['criticality'] ?? null,
                'packs' => isset($row['packs']) ? (int)$row['packs'] : null,
                'estLineCostMinor' => isset($row['estLineCostMinor']) ? (int)$row['estLineCostMinor'] : null,
                'priceStatus' => ($row['estLineCostMinor'] ?? null) === null ? 'unpriced' : 'estimated',
                'onOrderStale' => (bool)($row['onOrderStale'] ?? false),
                'usageSpike' => (bool)($row['usageSpike'] ?? false),
            ];
            $items[] = [
                'item' => array_intersect_key($item, array_fill_keys(['id', 'sku', 'name', 'category', 'uom', 'trackMode'], true)),
                'estimate' => $estimate,
            ];
        }
        $meta = is_array($result['meta'] ?? null) ? $result['meta'] : [];
        $categories = [];
        foreach (is_array($meta['byCategory'] ?? null) ? $meta['byCategory'] : [] as $category) {
            if (!is_array($category)) {
                continue;
            }
            $categories[] = array_intersect_key($category, array_fill_keys([
                'category', 'estTotalMinor', 'unpricedCount', 'budgetMinor', 'spentMtdMinor',
                'remainingMinor', 'emergencyMinor', 'budgetState', 'budgetDeltaMinor',
            ], true));
        }
        return [
            'items' => $items,
            'total' => max(0, (int)($result['total'] ?? count($items))),
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => $offset + count($items) < (int)($result['total'] ?? count($items)) && $offset + $limit <= self::MAX_OFFSET
                ? $offset + $limit
                : null,
            'estimateType' => 'native_replenishment_planning_estimate',
            'currencyCode' => null,
            'amountUnitNote' => 'Estimated costs and budgets are native integer minor units; InventoryCheck does not supply a currency code here.',
            'summary' => array_intersect_key($meta, array_fill_keys(['estTotalMinor', 'unpricedCount', 'staleOnOrderCount', 'budgetState'], true)),
            'byCategory' => $categories,
        ];
    }

    public function reservationsForItem(array $args, string $uid): array {
        $this->access->assertOfficeAccess($uid);
        $itemId = $this->positiveInt($args['itemId'] ?? null, 'itemId');
        $rows = $this->native->reservations()->listForItem($uid, $itemId);
        $items = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $items[] = array_intersect_key($row, array_fill_keys([
                'id', 'itemId', 'locationId', 'locationName', 'personId', 'qty', 'fromTs', 'toTs',
                'status', 'convertedLoanId', 'createdAt', 'eventLabel',
            ], true));
            $last = array_key_last($items);
            if (isset($items[$last]['qty']) && is_int($items[$last]['qty'])) {
                $items[$last]['qty'] = $this->rules->toDisplay($items[$last]['qty']);
            }
        }
        return [
            'itemId' => $itemId,
            'items' => $items,
            'limit' => 200,
            'paginationAvailable' => false,
            'possiblyTruncated' => count($items) === 200,
        ];
    }

    public function readReservation(array $args, string $uid): array {
        $this->access->assertOfficeAccess($uid);
        $id = $this->positiveInt($args['reservationId'] ?? null, 'reservationId');
        $reservation = $this->native->reservationMapper()->findById($id);
        // Use the authoritative native access services before returning the mapper row.
        $item = $this->native->items()->get($uid, (int)$reservation->getItemId());
        $location = $this->native->locations()->get($uid, (int)$reservation->getLocationId());
        $row = $reservation->toApi();
        $row['qty'] = $this->rules->toDisplay((int)$row['qty']);
        $row['itemName'] = (string)($item['name'] ?? '');
        $row['locationName'] = (string)($location['name'] ?? '');
        return ['reservation' => array_intersect_key($row, array_fill_keys([
            'id', 'itemId', 'itemName', 'locationId', 'locationName', 'personId', 'qty', 'fromTs', 'toTs',
            'status', 'convertedLoanId', 'createdAt', 'eventLabel',
        ], true))];
    }

    public function loans(array $args, string $uid): array {
        $this->access->assertOfficeAccess($uid);
        $limit = $this->limit($args);
        $offset = $this->offset($args);
        $personId = isset($args['personId']) ? $this->positiveInt($args['personId'], 'personId') : null;
        if ($personId !== null) {
            $result = $this->native->loans()->forPerson($uid, $personId, $limit, $offset);
            $open = array_map(fn (array $loan): array => $this->publicLoan($loan), $result['open'] ?? []);
            $history = array_map(fn (array $loan): array => $this->publicLoan($loan), $result['history'] ?? []);
            $hasMore = count($open) === $limit || count($history) === $limit;
            return [
                'personId' => $personId,
                'open' => $open,
                'history' => $history,
                'limitPerList' => $limit,
                'offset' => $offset,
                'nextOffset' => $hasMore && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null,
            ];
        }
        $overdueOnly = ($args['overdueOnly'] ?? false) === true;
        $result = $this->native->loans()->overview($uid, $overdueOnly, $limit, $offset);
        $loans = array_map(fn (array $loan): array => $this->publicLoan($loan), $result['loans'] ?? []);
        $counts = is_array($result['counts'] ?? null) ? $result['counts'] : [];
        return [
            'loans' => $loans,
            'counts' => array_intersect_key($counts, array_fill_keys(['open', 'overdue', 'dueToday'], true)),
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => count($loans) === $limit && $offset + $limit <= self::MAX_OFFSET ? $offset + $limit : null,
        ];
    }

    private function publicLoan(array $loan): array {
        foreach (['qty', 'qtyReturned', 'outstanding'] as $field) {
            if (isset($loan[$field]) && is_int($loan[$field])) {
                $loan[$field] = $this->rules->toDisplay($loan[$field]);
            }
        }
        return array_intersect_key($loan, array_fill_keys([
            'id', 'itemId', 'itemName', 'personId', 'personName', 'locationId', 'locationLabel', 'qty', 'qtyReturned',
            'outstanding', 'status', 'dueAt', 'overdue', 'lotCode', 'checkedOutAt', 'checkedOutBy', 'returnedAt',
            'checkedInBy', 'conditionOut', 'conditionIn', 'note', 'damageNote', 'hasSignature', 'hasDamagePhoto',
        ], true));
    }

    private function displayQty(mixed $value): mixed {
        return is_int($value) ? $this->rules->toDisplay($value) : $value;
    }

    private function limit(array $args): int {
        return max(1, min(self::MAX_LIMIT, (int)($args['limit'] ?? 50)));
    }

    private function offset(array $args): int {
        return max(0, min(self::MAX_OFFSET, (int)($args['offset'] ?? 0)));
    }

    private function positiveInt(mixed $value, string $field): int {
        if ((!is_int($value) && !(is_string($value) && ctype_digit($value))) || (int)$value < 1) {
            throw new \InvalidArgumentException($field . ' must be a positive integer.');
        }
        return (int)$value;
    }
}
