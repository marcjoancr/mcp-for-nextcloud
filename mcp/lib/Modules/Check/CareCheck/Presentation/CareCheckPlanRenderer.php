<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class CareCheckPlanRenderer {
    public static function catalogTask(array $plan): string {
        $state = $plan['draft'] ?? $plan['state'] ?? $plan['after'] ?? $plan;
        return sprintf('Create active CareCheck global catalogue task %s: %s%s. Staff can select it on future visits.',
            PlanText::quoted((string)($state['code'] ?? '')), PlanText::quoted((string)($state['label'] ?? '')),
            isset($state['requiresQualification']) ? ' (' . PlanText::quoted((string)$state['requiresQualification']) . ')' : '');
    }
}
