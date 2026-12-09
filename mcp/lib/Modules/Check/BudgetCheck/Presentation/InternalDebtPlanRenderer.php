<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class InternalDebtPlanRenderer {
    public function render(string $tool, array $plan): ?string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['id'], $target['name'])) {
            return null;
        }
        $details = match ($tool) {
            'budgetcheck_record_internal_debt' => $this->debt($target, $after),
            'budgetcheck_record_internal_settlement' => $this->settlement($before, $after),
            'budgetcheck_reverse_internal_settlement' => $this->reversal($before, $plan['settlement'] ?? [], $after),
            'budgetcheck_cancel_internal_debt' => $this->cancellation($before, $after),
            default => null,
        };
        if ($details === null) {
            return null;
        }
        $lines = [Translator::t('BudgetCheck workspace %s (ID %s).', [
            PlanText::quoted($target['name']), PlanText::inline((string)$target['id']),
        ]), ...$details];
        $lines[] = Translator::t('This changes the internal debt record only. It does not transfer money or post a BudgetCheck transaction.');
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.\d{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
        }
        return implode("\n\n", $lines);
    }

    private function debt(array $target, array $after): ?array {
        if (!isset($target['currency'], $target['decimals'], $after['title'], $after['debtorId'], $after['creditorId'], $after['amountMinor'], $after['incurredOn'])) {
            return null;
        }
        return [
            Translator::t('Record internal debt %s for %s on %s.', [
                PlanText::quoted($after['title']),
                self::amount($target['currency'], $target['decimals'], $after['amountMinor']),
                PlanText::inline($after['incurredOn']),
            ]),
            Translator::t('Debtor %s · creditor %s.', [PlanText::quoted($after['debtorId']), PlanText::quoted($after['creditorId'])]),
        ];
    }

    private function settlement(array $before, array $after): ?array {
        if (!isset($before['title'], $before['id'], $before['currency'], $before['currencyDecimals'], $before['outstandingMinor'],
            $after['amountMinor'], $after['paidOn'], $after['outstandingMinor'])) {
            return null;
        }
        $money = static fn (int $minor): string => self::amount($before['currency'], $before['currencyDecimals'], $minor);
        $amount = $money($after['amountMinor']);
        $date = PlanText::inline($after['paidOn']);
        $title = PlanText::quoted($before['title']);
        $id = PlanText::inline((string)$before['id']);
        $compensation = ($after['settlementType'] ?? 'payment') === 'expense_compensation';
        $lines = [$compensation
            ? Translator::t('Record an expense compensation of %s on %s for internal debt %s (ID %s).', [$amount, $date, $title, $id])
            : Translator::t('Record a payment of %s made on %s for internal debt %s (ID %s).', [$amount, $date, $title, $id]),
        ];
        if (isset($after['concept'])) {
            $lines[] = Translator::t('Settlement concept %s.', [PlanText::quoted($after['concept'])]);
        }
        $lines[] = Translator::t('Outstanding balance %s → %s.', [$money($before['outstandingMinor']), $money($after['outstandingMinor'])]);
        return $lines;
    }

    private function cancellation(array $before, array $after): ?array {
        if (!isset($before['title'], $before['id'], $before['currency'], $before['currencyDecimals'],
            $before['outstandingMinor'], $after['reason'])) {
            return null;
        }
        return [
            Translator::t('Cancel internal debt %s (ID %s).', [PlanText::quoted($before['title']), PlanText::inline((string)$before['id'])]),
            Translator::t('Outstanding balance %s → %s.', [
                self::amount($before['currency'], $before['currencyDecimals'], $before['outstandingMinor']),
                self::amount($before['currency'], $before['currencyDecimals'], 0),
            ]),
            Translator::t('Cancellation reason %s.', [PlanText::quoted($after['reason'])]),
        ];
    }

    private function reversal(array $before, array $settlement, array $after): ?array {
        if (!isset($before['title'], $before['id'], $before['currency'], $before['currencyDecimals'], $before['outstandingMinor'],
            $settlement['id'], $settlement['amountMinor'], $after['reason'], $after['outstandingMinor'])) {
            return null;
        }
        $money = static fn (int $minor): string => self::amount($before['currency'], $before['currencyDecimals'], $minor);
        return [
            Translator::t('Reverse settlement %s of %s for internal debt %s (ID %s).', [
                PlanText::inline((string)$settlement['id']), $money($settlement['amountMinor']), PlanText::quoted($before['title']),
                PlanText::inline((string)$before['id']),
            ]),
            Translator::t('Outstanding balance %s → %s.', [$money($before['outstandingMinor']), $money($after['outstandingMinor'])]),
            Translator::t('Reversal reason %s.', [PlanText::quoted($after['reason'])]),
        ];
    }

    private static function amount(string $currency, int $decimals, int $minor): string {
        if ($decimals === 0) {
            return PlanText::inline($currency . ' ' . $minor);
        }
        $factor = 10 ** $decimals;
        $amount = intdiv($minor, $factor) . '.' . str_pad((string)($minor % $factor), $decimals, '0', STR_PAD_LEFT);
        return PlanText::inline($currency . ' ' . $amount);
    }
}
