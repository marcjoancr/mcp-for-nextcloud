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

final class BudgetCheckSetupPlanRenderer {
    public function workspace(array $plan): ?string {
        $after = $plan['after'] ?? [];
        if (!isset($after['name'], $after['type'])) {
            return null;
        }

        $lines = [
            'Create BudgetCheck workspace ' . PlanText::quoted((string)$after['name']),
            'Type · ' . PlanText::inline((string)$after['type']),
        ];
        $fields = [
            'currencyCode' => 'Currency',
            'timezone' => 'Time zone',
            'privacyMode' => 'Privacy',
            'fiscalYearStartMonth' => 'Fiscal year starts in month',
            'primaryPlanningYear' => 'Planning year',
            'projectStartDate' => 'Project starts',
            'projectEndDate' => 'Project ends',
            'projectTotalCapMinor' => 'Project budget cap in minor units',
            'billingStartDate' => 'Bookings start',
            'billingEndDate' => 'Bookings end',
            'defaultVatRateBp' => 'Default VAT rate in basis points',
        ];
        foreach ($fields as $field => $label) {
            if (array_key_exists($field, $after)) {
                $value = $after[$field];
                if ($field === 'projectTotalCapMinor') {
                    $value = (string)$value . ' minor units of ' . (string)($after['currencyCode'] ?? 'the workspace currency');
                }
                $lines[] = $label . ' · ' . PlanText::inline((string)$value);
            }
        }
        return self::withOperation($lines, $plan);
    }

    public function category(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['workspaceName'], $target['workspaceId'], $after['name'], $after['type'])) {
            return null;
        }
        $lines = [
            'Create ' . PlanText::inline((string)$after['type']) . ' category ' . PlanText::quoted((string)$after['name']),
            'Workspace · ' . PlanText::quoted((string)$target['workspaceName'])
                . ' (ID ' . PlanText::inline((string)$target['workspaceId']) . ')',
        ];
        if (array_key_exists('groupKey', $after)) {
            $lines[] = 'Group · ' . PlanText::quoted((string)$after['groupKey']);
        }
        if (array_key_exists('isSpecial', $after)) {
            $lines[] = 'Special category · ' . ($after['isSpecial'] ? 'yes' : 'no');
        }
        return self::withOperation($lines, $plan);
    }

    public function member(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['workspaceName'], $after['userId'], $after['role'])) {
            return null;
        }
        return self::withOperation([
            'Add Nextcloud user ' . PlanText::quoted((string)$after['userId'])
                . ' to BudgetCheck workspace ' . PlanText::quoted((string)$target['workspaceName']),
            'Role · ' . PlanText::inline((string)$after['role']),
        ], $plan);
    }

    public function memberUpdate(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['workspaceName'], $before['userId'], $before['role'], $after['role'])) {
            return null;
        }
        return self::withOperation([
            'Change role for ' . PlanText::quoted((string)$before['userId'])
                . ' in ' . PlanText::quoted((string)$target['workspaceName']),
            'Role · ' . PlanText::inline((string)$before['role']) . ' → ' . PlanText::inline((string)$after['role']),
        ], $plan);
    }

    public function memberRemove(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        if (!isset($target['workspaceName'], $before['userId'], $before['role'])) {
            return null;
        }
        return self::withOperation([
            'Remove ' . PlanText::quoted((string)$before['userId']) . ' from ' . PlanText::quoted((string)$target['workspaceName']),
            'Current role · ' . PlanText::inline((string)$before['role']),
        ], $plan);
    }

    public function group(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['workspaceName'], $after['groupId'], $after['role'])) {
            return null;
        }
        return self::withOperation([
            'Add Nextcloud group ' . PlanText::quoted((string)$after['groupId'])
                . ' to BudgetCheck workspace ' . PlanText::quoted((string)$target['workspaceName']),
            'Role · ' . PlanText::inline((string)$after['role']),
        ], $plan);
    }

    public function groupUpdate(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['workspaceName'], $before['groupId'], $before['role'], $after['role'])) {
            return null;
        }
        return self::withOperation([
            'Change role for Nextcloud group ' . PlanText::quoted((string)$before['groupId'])
                . ' in ' . PlanText::quoted((string)$target['workspaceName']),
            'Role · ' . PlanText::inline((string)$before['role']) . ' → ' . PlanText::inline((string)$after['role']),
        ], $plan);
    }

    public function groupRemove(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        if (!isset($target['workspaceName'], $before['groupId'], $before['role'])) {
            return null;
        }
        return self::withOperation([
            'Remove Nextcloud group ' . PlanText::quoted((string)$before['groupId'])
                . ' from ' . PlanText::quoted((string)$target['workspaceName']),
            'Current role · ' . PlanText::inline((string)$before['role']),
        ], $plan);
    }

    public function recurringExpense(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['workspaceName'], $target['categoryName'], $target['currencyCode'], $target['currencyDecimals'],
            $after['title'], $after['amountMinor'], $after['frequency'], $after['startDate'], $after['postingMode'])) {
            return null;
        }

        $lines = [
            'Create recurring expense ' . PlanText::quoted((string)$after['title'])
                . ' in ' . PlanText::quoted((string)$target['workspaceName']),
            'Amount · ' . self::amount($target['currencyCode'], (int)$target['currencyDecimals'], (int)$after['amountMinor']),
            'Category · ' . PlanText::quoted((string)$target['categoryName']),
            'Frequency · ' . PlanText::inline((string)$after['frequency']),
            'Interval · ' . PlanText::inline((string)($after['intervalCount'] ?? 1)),
            'Starts · ' . PlanText::inline((string)$after['startDate']),
            'Ends · ' . PlanText::inline((string)($after['endDate'] ?? 'no end date')),
        ];
        $lines[] = ($after['postingMode'] === 'book')
            ? 'Posting · due rules will post booked transactions automatically'
            : 'Posting · due rules will create planned transactions';
        return self::withOperation($lines, $plan);
    }

    public function recurringExpenseUpdate(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $before = $plan['before'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['workspaceName'], $target['ruleId'], $target['currencyCode'], $target['currencyDecimals'],
            $before['title'], $before['amountMinor'], $before['isActive']) || $after === []) {
            return null;
        }
        $lines = [
            'Update recurring expense ' . PlanText::quoted((string)$before['title'])
                . ' in ' . PlanText::quoted((string)$target['workspaceName']),
        ];
        if (array_key_exists('title', $after)) {
            $lines[] = 'Title · ' . PlanText::quoted((string)$after['title']);
        }
        if (array_key_exists('amountMinor', $after)) {
            $lines[] = 'Amount · ' . self::amount($target['currencyCode'], (int)$target['currencyDecimals'], (int)$before['amountMinor'])
                . ' → ' . self::amount($target['currencyCode'], (int)$target['currencyDecimals'], (int)$after['amountMinor']);
        }
        foreach (['frequency' => 'Frequency', 'intervalCount' => 'Interval', 'startDate' => 'Starts', 'nextDueDate' => 'Next due date'] as $field => $label) {
            if (array_key_exists($field, $after)) {
                $lines[] = $label . ' · ' . PlanText::inline((string)$after[$field]);
            }
        }
        if (array_key_exists('endDate', $after)) {
            $endDate = $after['endDate'];
            $lines[] = 'Ends · ' . ($endDate === null ? 'no end date' : PlanText::inline((string)$endDate));
        }
        if (array_key_exists('isActive', $after)) {
            $lines[] = 'Rule · ' . ($after['isActive'] ? 'active' : 'paused');
        }
        if (array_key_exists('postingMode', $after)) {
            $lines[] = 'Posting · ' . self::postingMode((string)$before['postingMode'])
                . ' → ' . self::postingMode((string)$after['postingMode']);
        } else {
            $lines[] = 'Posting · ' . self::postingMode((string)$before['postingMode']) . ' (unchanged)';
        }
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

    private static function postingMode(string $mode): string {
        return $mode === 'book' ? 'automatic booked transactions' : 'planned transactions';
    }
}
