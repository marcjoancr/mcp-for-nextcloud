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
    public function renderProject(array $plan): ?string {
        if (!isset($plan['target']['customerId'], $plan['target']['customerName'], $plan['after']['name'])) { return null; }
        return implode("\n\n", [
            Translator::t('Create project %s for customer %s (ID %s).', [
                PlanText::quoted($plan['after']['name']), PlanText::quoted($plan['target']['customerName']),
                PlanText::inline((string)$plan['target']['customerId']),
            ]),
            Translator::t('New project status · %s', [PlanText::inline((string)($plan['after']['status'] ?? 'Active'))]),
        ]);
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
