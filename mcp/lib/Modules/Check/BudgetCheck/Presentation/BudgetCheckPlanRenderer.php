<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class BudgetCheckPlanRenderer {
    public function attachReceipt(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $receipt = $plan['after']['receipt'] ?? [];
        if (!isset($target['workspaceName'], $target['transactionTitle'], $target['transactionId'], $receipt['name'], $receipt['fileId'])) {
            return null;
        }
        return self::withOperation([
            'Link receipt ' . PlanText::quoted($receipt['name']) . ' (file #' . PlanText::inline((string)$receipt['fileId']) . ').',
            'Transaction #' . PlanText::inline((string)$target['transactionId']) . ' · ' . PlanText::quoted($target['transactionTitle'])
                . ' · ' . PlanText::quoted($target['workspaceName']),
            'People reviewing this transaction will need access to the original file in Nextcloud.',
        ], $plan);
    }

    public function removeReceipt(array $plan): ?string {
        $target = $plan['target'] ?? [];
        if (!isset($target['fileName'], $target['receiptId'], $target['transactionTitle'], $target['workspaceName'])) {
            return null;
        }
        return self::withOperation([
            'Remove the receipt link for ' . PlanText::quoted((string)$target['fileName'])
                . ' (ID ' . PlanText::inline((string)$target['receiptId']) . ').',
            'Transaction · ' . PlanText::quoted((string)$target['transactionTitle'])
                . ' in ' . PlanText::quoted((string)$target['workspaceName']),
            'The original file remains in Nextcloud Files.',
        ], $plan);
    }

    public function transactionDelete(array $plan): ?string {
        $before = $plan['before'] ?? [];
        if (!isset($before['title'], $before['transactionId'], $before['version'], $before['bookingDate'])) {
            return null;
        }
        return self::withOperation([
            'Remove BudgetCheck transaction ' . PlanText::quoted((string)$before['title'])
                . ' (ID ' . PlanText::inline((string)$before['transactionId']) . ').',
            'Booking date · ' . PlanText::inline((string)$before['bookingDate']),
            'Version · ' . PlanText::inline((string)$before['version']),
            'BudgetCheck retains the deleted ledger record and preserves original Files documents.',
        ], $plan);
    }

    public function transactionPromote(array $plan): ?string {
        $before = $plan['before'] ?? [];
        if (!isset($before['title'], $before['transactionId'], $before['bookingDate'], $before['currencyCode'], $before['amountMinor'], $before['currencyDecimals'])) {
            return null;
        }
        return self::withOperation([
            'Book planned BudgetCheck transaction ' . PlanText::quoted((string)$before['title'])
                . ' (ID ' . PlanText::inline((string)$before['transactionId']) . ').',
            'Booking date · ' . PlanText::inline((string)$before['bookingDate']),
            'Amount · ' . self::amount((string)$before['currencyCode'], (int)$before['currencyDecimals'], (int)$before['amountMinor']),
            'The same ledger row is booked. Payment status remains unknown.',
        ], $plan);
    }

    public function transactionUpdate(array $plan): ?string {
        $before = $plan['before'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($before['transactionId'], $before['workspaceId'], $before['version'])) {
            return null;
        }
        $lines = [
            'Correct BudgetCheck transaction #' . PlanText::inline((string)$before['transactionId'])
                . ' in workspace #' . PlanText::inline((string)$before['workspaceId']),
            'Version · ' . PlanText::inline((string)$before['version']),
        ];
        if (array_key_exists('title', $after)) {
            $lines[] = 'Title · ' . PlanText::quoted((string)$before['title'])
                . ' → ' . PlanText::quoted((string)$after['title']);
        }
        if (array_key_exists('notes', $after)) {
            $lines[] = 'Notes will ' . (($after['notes'] ?? '') === '' ? 'be cleared.' : 'be changed.');
        }
        if (array_key_exists('amountMinor', $after)) {
            $decimals = max(0, min(4, (int)$before['currencyDecimals']));
            $currency = (string)$before['currencyCode'];
            $lines[] = 'Amount · ' . self::amount($currency, $decimals, (int)$before['amountMinor'])
                . ' → ' . self::amount($currency, $decimals, (int)$after['amountMinor']);
        }
        $settings = [
            'categoryId' => 'Category ID', 'direction' => 'Direction', 'bookingDate' => 'Booking date',
            'isSpecial' => 'Special transaction', 'externalRef' => 'External reference',
            'payeeId' => 'Counterparty ID', 'payeeName' => 'Counterparty name',
            'bookingStatusId' => 'Booking status ID', 'entryAmountBasis' => 'Amount basis',
            'vatRateBp' => 'VAT rate in basis points',
        ];
        foreach ($settings as $field => $label) {
            if (array_key_exists($field, $after)) {
                $lines[] = $label . ' · ' . self::transactionField($before[$field] ?? null)
                    . ' → ' . self::transactionField($after[$field]);
            }
        }
        return self::withOperation($lines, $plan);
    }

    private static function transactionField(mixed $value): string {
        return match (true) {
            $value === null || $value === '' => 'Unset',
            is_bool($value) => $value ? 'Yes' : 'No',
            is_scalar($value) => PlanText::quoted((string)$value),
            default => '',
        };
    }

    public function transaction(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['direction'], $after['bookingDate'], $after['amountMinor'], $after['currencyCode'],
            $after['currencyDecimals'], $after['title'], $after['categoryName'])) {
            return null;
        }
        $lines = [
            'Create a ' . PlanText::inline((string)$after['direction'])
                . ' transaction in ' . PlanText::quoted((string)$after['workspaceName']),
            'Amount · ' . self::amount((string)$after['currencyCode'], (int)$after['currencyDecimals'], (int)$after['amountMinor'])
                . ' (' . PlanText::inline((string)$after['amountMinor']) . ' minor units)',
            'Category · ' . PlanText::quoted((string)$after['categoryName'])
                . ' · Date · ' . PlanText::inline((string)$after['bookingDate']),
            'Title · ' . PlanText::quoted((string)$after['title']),
        ];
        if (($after['notes'] ?? null) !== null && $after['notes'] !== '') {
            $lines[] = 'Notes · ' . PlanText::quoted((string)$after['notes']);
        }
        return self::withOperation($lines, $plan);
    }

    public function render(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        $planned = $after['planned'] ?? [];
        if (!isset($target['workspaceId'], $target['workspaceName'], $target['categoryId'], $target['categoryName'],
            $after['yearMonth'], $planned['decimal'], $planned['currency'], $planned['minor'])) {
            return null;
        }
        $lines = [
            Translator::t('Household workspace %s (ID %s).', [
                PlanText::quoted($target['workspaceName']),
                PlanText::inline((string)$target['workspaceId']),
            ]),
            Translator::t('Add a %s target of %s (%s minor units) for %s.', [
                PlanText::quoted($target['categoryName']),
                PlanText::inline($planned['currency'] . ' ' . $planned['decimal']),
                PlanText::inline((string)$planned['minor']),
                PlanText::quoted($after['yearMonth']),
            ]),
        ];
        return self::withOperation($lines, $plan);
    }

    /** @param list<string> $lines */
    private static function withOperation(array $lines, array $plan): string {
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.\d{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
        }
        return implode("\n\n", $lines);
    }

    private static function amount(string $currency, int $decimals, int $minor): string {
        if ($decimals === 0) {
            $value = (string)$minor;
        } else {
            $factor = 10 ** $decimals;
            $value = intdiv($minor, $factor) . '.' . str_pad((string)($minor % $factor), $decimals, '0', STR_PAD_LEFT);
        }
        return PlanText::inline($currency . ' ' . $value);
    }
}
