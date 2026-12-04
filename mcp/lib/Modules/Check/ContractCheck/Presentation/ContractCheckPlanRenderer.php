<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Presentation;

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
        foreach (['title', 'refNo', 'endDate', 'notes'] as $field) {
            if (($plan['before'][$field] ?? null) !== ($plan['after'][$field] ?? null)) {
                $lines[] = $field . ' · ' . PlanText::quoted((string)($plan['after'][$field] ?? ''));
            }
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\\.[0-9]{1,12}\\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
    }

    public static function draft(array $plan): ?string {
        if (!isset($plan['after']['title'], $plan['after']['endDate'], $plan['after']['ownerUid'])) {
            return null;
        }
        $after = $plan['after'];
        $lines = [
            'Draft ' . PlanText::quoted($after['title']),
            'Type · ' . PlanText::inline($after['type']),
            'End date · ' . PlanText::inline($after['endDate']),
            'Notice · ' . PlanText::inline($after['noticeValue'] . ' ' . $after['noticeUnit'] . ' · ' . $after['noticeAnchor']),
            'Visibility · ' . PlanText::inline($after['scope']),
            'Owner · ' . PlanText::quoted($after['ownerUid']),
        ];
        if (isset($after['refNo'])) {
            $lines[] = 'Reference · ' . PlanText::quoted($after['refNo']);
        }
        $operation = $plan['operation_id'] ?? '';
        if (is_string($operation) && preg_match('/^[a-f0-9]{32}\.[0-9]{1,12}\.[a-f0-9]{64}$/D', $operation) === 1) {
            $lines[] = 'When confirming, repeat operation_id ' . PlanText::code($operation) . '.';
        }
        return implode("\n\n", $lines);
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
