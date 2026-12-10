<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Presentation;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ContractCheckPlanRenderer {
    public static function linkDocument(array $plan): ?string {
        if (!isset($plan['target']['contractId'], $plan['target']['title'], $plan['after']['fileId'], $plan['after']['kind'])) { return null; }
        return implode("\n\n", [
            'Link file ' . PlanText::quoted((string)($plan['after']['name'] ?? '')) . ' (ID ' . PlanText::inline((string)$plan['after']['fileId']) . ')',
            'Contract ' . PlanText::quoted($plan['target']['title']) . ' (ID ' . PlanText::inline((string)$plan['target']['contractId']) . ')',
            'Document kind · ' . PlanText::inline((string)$plan['after']['kind']),
        ]);
    }

    public static function update(array $plan): ?string {
        if (!isset($plan['target']['id'], $plan['target']['title'], $plan['target']['revision'], $plan['after']['title'])) { return null; }
        $lines = [
            'Update contract ' . PlanText::quoted($plan['target']['title']) . ' (ID ' . PlanText::inline((string)$plan['target']['id']) . ')',
            'Revision · ' . PlanText::inline((string)$plan['target']['revision']),
        ];
        foreach (['title', 'refNo', 'type', 'partnerId', 'ownerUid', 'scope', 'signedAt', 'startDate', 'endDate', 'termKind', 'renewalValue', 'renewalUnit', 'noticeValue', 'noticeUnit', 'noticeAnchor', 'costCenter', 'notes'] as $field) {
            if (($plan['before'][$field] ?? null) !== ($plan['after'][$field] ?? null)) {
                $value = $plan['after'][$field] ?? null;
                $display = $value === null ? ($field === 'ownerUid' ? '(unassigned)' : '(none)') : (string)$value;
                $lines[] = $field . ' · ' . PlanText::quoted($display);
            }
        }
        if (($plan['before']['tags'] ?? []) !== ($plan['after']['tags'] ?? [])) {
            $lines[] = 'tags · ' . implode(', ', array_map(PlanText::quoted(...), $plan['after']['tags'] ?? []));
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function draft(array $plan): ?string {
        if (!isset($plan['after']['title'], $plan['after']['termKind']) || !array_key_exists('endDate', $plan['after'])) {
            return null;
        }
        $after = $plan['after'];
        $lines = [
            'Draft ' . PlanText::quoted($after['title']),
            'Type · ' . PlanText::inline($after['type']),
            'Term · ' . PlanText::inline($after['termKind']),
            'Visibility · ' . PlanText::inline($after['scope']),
            'Owner · ' . PlanText::quoted((string)($after['ownerUid'] ?? 'unassigned')),
        ];
        foreach (['signedAt' => 'Signed', 'startDate' => 'Start', 'endDate' => 'End'] as $field => $label) {
            if (is_string($after[$field] ?? null)) {
                $lines[] = $label . ' · ' . PlanText::inline($after[$field]);
            }
        }
        if (($after['termKind'] ?? null) === 'auto_renew') {
            $lines[] = 'Renewal · ' . PlanText::inline($after['renewalValue'] . ' ' . $after['renewalUnit']);
        }
        if (($after['noticeAnchor'] ?? null) === 'anytime') {
            $lines[] = 'Notice · Anytime';
        } elseif (isset($after['noticeValue'], $after['noticeUnit'], $after['noticeAnchor'])) {
            $lines[] = 'Notice · ' . PlanText::inline($after['noticeValue'] . ' ' . $after['noticeUnit'] . ' · ' . $after['noticeAnchor']);
        }
        if (isset($after['partnerId'])) {
            $lines[] = 'Party ID · ' . PlanText::inline((string)$after['partnerId']);
        }
        if (isset($after['costCenter'])) {
            $lines[] = 'Cost center · ' . PlanText::quoted($after['costCenter']);
        }
        if (($after['tags'] ?? []) !== []) {
            $lines[] = 'Tags · ' . implode(', ', array_map(PlanText::quoted(...), $after['tags']));
        }
        if (isset($after['refNo'])) {
            $lines[] = 'Reference · ' . PlanText::quoted($after['refNo']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function unlinkDocument(array $plan): ?string {
        if (!isset($plan['target']['title'], $plan['before']['id'], $plan['before']['name'])) {
            return null;
        }
        return Translator::t('Unlink document %s (ID %s) from contract %s.', [
            PlanText::quoted((string)$plan['before']['name']),
            PlanText::inline((string)$plan['before']['id']),
            PlanText::quoted((string)$plan['target']['title']),
        ]);
    }

    public static function renewalTask(array $plan): ?string {
        if (!isset($plan['contract']['id'], $plan['task']['summary'], $plan['calendar']['path'])) {
            return null;
        }
        $before = $plan['beforeTask'] ?? null;
        $task = $plan['task'];
        return implode("\n", [
            ($before === null ? 'Create renewal task for contract #' : 'Update renewal task for contract #') . (int)$plan['contract']['id'],
            'Calendar · ' . PlanText::code($plan['calendar']['path']),
            'Summary · ' . PlanText::quoted($task['summary']),
            'Due date · ' . PlanText::inline($task['due']),
            'Task status · ' . PlanText::inline($task['status']) . ($before === null ? '' : ' (before ' . PlanText::inline($before['status']) . ')'),
            'Nextcloud contract notifications have their own schedule.',
            empty($plan['shared']) ? 'The calendar is personal.' : 'Confirm the shared calendar change with confirm_shared=true.',
        ]);
    }

    public static function reviewTask(array $plan): ?string {
        if (!isset($plan['contract']['id'], $plan['contract']['revision'], $plan['task']['summary'], $plan['calendar']['path'])) {
            return null;
        }
        $lines = [
            'Create a review task for contract ' . PlanText::inline((string)$plan['contract']['id']),
            'Contract revision · ' . PlanText::inline((string)$plan['contract']['revision']),
            'Task · ' . PlanText::quoted((string)$plan['task']['summary']),
            'Calendar · ' . PlanText::quoted((string)$plan['calendar']['path']),
        ];
        if (!empty($plan['shared'])) {
            $lines[] = 'Shared calendar · confirm_shared=true is also required.';
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }
}
