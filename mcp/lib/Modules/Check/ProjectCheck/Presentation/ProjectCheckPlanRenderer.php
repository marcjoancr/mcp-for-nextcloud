<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ProjectCheckPlanRenderer {
    public function renderUpdateTimeEntry(array $plan): ?string {
        if (!isset($plan['target']['timeEntryId']) || !is_array($plan['after'] ?? null) || $plan['after'] === []) { return null; }
        $lines = [Translator::t('Update your time entry (ID %s).', [PlanText::inline((string)$plan['target']['timeEntryId'])])];
        foreach (['date' => Translator::t('Date'), 'hours' => Translator::t('Duration in hours'), 'description' => Translator::t('Description')] as $field => $label) {
            if (array_key_exists($field, $plan['after'])) {
                $value = (string)$plan['after'][$field];
                $lines[] = $label . ': ' . ($field === 'description' ? PlanText::quoted($value) : PlanText::inline($value));
            }
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
        }
        return implode("\n\n", $lines);
    }

    public function renderCustomer(array $plan): ?string {
        if (!isset($plan['after']['name'])) { return null; }
        $lines = [Translator::t('Create ProjectCheck customer %s.', [PlanText::quoted($plan['after']['name'])])];
        foreach (['email' => Translator::t('Email'), 'phone' => Translator::t('Phone'), 'contact_person' => Translator::t('Contact person'), 'address' => Translator::t('Address')] as $field => $label) {
            if (isset($plan['after'][$field])) {
                $lines[] = $label . ': ' . PlanText::quoted((string)$plan['after'][$field]);
            }
        }
        return implode("\n\n", $lines);
    }

    public function renderBudget(array $plan): ?string {
        if (!isset($plan['target']['id'], $plan['target']['name'])
            || !array_intersect(['total_budget', 'hourly_rate', 'cost_rate_mode'], array_keys($plan['after'] ?? []))) {
            return null;
        }
        $lines = [Translator::t('Update the budget for project %s (ID %s).', [
            PlanText::quoted($plan['target']['name']),
            PlanText::inline((string)$plan['target']['id']),
        ])];
        foreach (['total_budget' => Translator::t('Total budget'), 'hourly_rate' => Translator::t('Hourly rate'), 'cost_rate_mode' => Translator::t('Cost rate mode')] as $field => $label) {
            if (array_key_exists($field, $plan['after'])) {
                $lines[] = $label . ': ' . PlanText::inline((string)$plan['after'][$field]);
            }
        }
        return implode("\n\n", $lines);
    }

    public function renderProject(array $plan): ?string {
        if (!isset($plan['target']['customerId'], $plan['target']['customerName'], $plan['after']['name'])) { return null; }
        $lines = [
            Translator::t('Create project %s for customer %s (ID %s).', [
                PlanText::quoted($plan['after']['name']), PlanText::quoted($plan['target']['customerName']),
                PlanText::inline((string)$plan['target']['customerId']),
            ]),
            Translator::t('New project status · %s', [PlanText::inline((string)($plan['after']['status'] ?? 'Active'))]),
        ];
        foreach (['total_budget' => Translator::t('Total budget'), 'hourly_rate' => Translator::t('Hourly rate'), 'cost_rate_mode' => Translator::t('Cost rate mode')] as $field => $label) {
            if (array_key_exists($field, $plan['after'])) {
                $lines[] = $label . ': ' . PlanText::inline((string)$plan['after'][$field]);
            }
        }
        return implode("\n\n", $lines);
    }

    public function renderCustomerProject(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $customer = $target['customer'] ?? [];
        $project = $plan['projectAfter'] ?? [];
        if (!isset($customer['mode'], $customer['name'], $project['name'])) { return null; }
        $lines = [];
        if ($customer['mode'] === 'new') {
            $lines[] = Translator::t('Create ProjectCheck customer %s.', [PlanText::quoted((string)$customer['name'])]);
            foreach (['email' => Translator::t('Email'), 'phone' => Translator::t('Phone'), 'contact_person' => Translator::t('Contact person'), 'address' => Translator::t('Address')] as $field => $label) {
                if (isset(($plan['customerAfter'] ?? [])[$field])) {
                    $lines[] = $label . ': ' . PlanText::quoted((string)$plan['customerAfter'][$field]);
                }
            }
        } elseif ($customer['mode'] === 'existing' && isset($customer['id'])) {
            $lines[] = Translator::t('Use existing ProjectCheck customer %s (ID %s).', [PlanText::quoted((string)$customer['name']), PlanText::inline((string)$customer['id'])]);
        } else { return null; }
        $lines[] = Translator::t('Create active ProjectCheck client project %s.', [PlanText::quoted((string)$project['name'])]);
        foreach (['total_budget' => Translator::t('Total budget'), 'hourly_rate' => Translator::t('Hourly rate'), 'cost_rate_mode' => Translator::t('Cost rate mode')] as $field => $label) {
            if (array_key_exists($field, $project)) { $lines[] = $label . ': ' . PlanText::inline((string)$project[$field]); }
        }
        return implode("\n\n", $lines);
    }

    public function renderEditProject(array $plan): ?string {
        $target = $plan['target'] ?? [];
        $after = $plan['after'] ?? [];
        if (!isset($target['id'], $target['name']) || $after === []) {
            return null;
        }
        $lines = [Translator::t('Project %s (ID %s).', [PlanText::quoted((string)$target['name']), PlanText::inline((string)$target['id'])])];
        $fields = [
            'name' => Translator::t('Name'),
            'short_description' => Translator::t('Description'),
            'detailed_description' => Translator::t('Detailed description'),
            'customer_id' => Translator::t('Customer ID'),
            'priority' => Translator::t('Priority'),
            'start_date' => Translator::t('Start date'),
            'end_date' => Translator::t('End date'),
            'tags' => Translator::t('Tags'),
        ];
        foreach ($fields as $field => $label) {
            if (!array_key_exists($field, $after)) {
                continue;
            }
            $previous = (string)($plan['before'][$field] ?? '—');
            $value = PlanText::quoted((string)$after[$field]);
            if ($field === 'customer_id' && isset($target['newCustomerName'])) {
                $value .= ' · ' . PlanText::quoted((string)$target['newCustomerName']);
            }
            $lines[] = $label . ' · ' . PlanText::quoted($previous) . ' → ' . $value;
        }
        return implode("\n\n", $lines);
    }

    public function renderCommercialPrice(array $plan): ?string {
        if (!isset($plan['target']['id'], $plan['target']['name'], $plan['after']['status'])) {
            return null;
        }
        $lines = [Translator::t('Update the commercial price of project %s (ID %s).', [
            PlanText::quoted((string)$plan['target']['name']), PlanText::inline((string)$plan['target']['id']),
        ])];
        foreach (['status' => Translator::t('Price status'), 'type' => Translator::t('Price type'), 'amount' => Translator::t('Commercial price amount'), 'currency' => Translator::t('Commercial price currency')] as $field => $label) {
            $before = PlanText::inline((string)($plan['before'][$field] ?? '—'));
            $after = PlanText::inline((string)($plan['after'][$field] ?? '—'));
            $lines[] = $label . ' · ' . $before . ' → ' . $after;
        }
        return implode("\n\n", $lines);
    }

    public function renderInternalProject(array $plan): ?string {
        if (!isset($plan['after']['name']) || ($plan['after']['project_type'] ?? null) !== 'internal') {
            return null;
        }
        return Translator::t('Create active internal project %s without a customer.', [PlanText::quoted((string)$plan['after']['name'])]);
    }

    public function renderTeam(array $plan): ?string {
        if (!isset($plan['target']['projectId'], $plan['target']['projectName'], $plan['target']['memberUserId'], $plan['after'])) {
            return null;
        }
        $lines = [Translator::t('Team member %s in project %s (ID %s).', [
            PlanText::quoted((string)$plan['target']['memberUserId']),
            PlanText::quoted((string)$plan['target']['projectName']), PlanText::inline((string)$plan['target']['projectId']),
        ])];
        foreach ([
            'action' => Translator::t('Membership action'), 'role' => Translator::t('Role'), 'initialHourlyRate' => Translator::t('Initial hourly rate'),
            'effectiveFrom' => Translator::t('Effective date'), 'hourlyRate' => Translator::t('Hourly rate'),
        ] as $field => $label) {
            if (isset($plan['after'][$field])) {
                $lines[] = $label . ' · ' . PlanText::inline((string)$plan['after'][$field]);
            }
        }
        return implode("\n\n", $lines);
    }

    public function renderStatus(array $plan): ?string {
        if (!isset($plan['target']['id'], $plan['target']['name'], $plan['before']['status'], $plan['after']['status'])) { return null; }
        return implode("\n\n", [
            Translator::t('Project %s (ID %s).', [PlanText::quoted($plan['target']['name']), PlanText::inline((string)$plan['target']['id'])]),
            Translator::t('Change status from %s to %s.', [PlanText::inline((string)$plan['before']['status']), PlanText::inline((string)$plan['after']['status'])]),
        ]);
    }

    public function render(array $plan): ?string {
        if (!isset($plan['target']['projectId'], $plan['target']['projectName'], $plan['after']['date'], $plan['after']['hours'])) {
            return null;
        }
        $lines = [
            Translator::t('Project %s (ID %s).', [
                PlanText::quoted($plan['target']['projectName']),
                PlanText::inline((string)$plan['target']['projectId']),
            ]),
            Translator::t('Time entry for %s · %s hours', [
                PlanText::quoted($plan['after']['date']),
                PlanText::inline((string)$plan['after']['hours']),
            ]),
        ];
        if (($plan['after']['description'] ?? '') !== '') {
            $lines[] = PlanText::quoted($plan['after']['description']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = Translator::t('When confirming, repeat operation_id %s.', [PlanText::code($operation)]);
        }
        return implode("\n\n", $lines);
    }
}
