<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class ProjectWorkspaceLinkPlanRenderer {
    public function link(array $plan): string {
        $target = $plan['target']['before'] ?? [];
        return implode("\n", [
            'Link project ' . (int)($target['projectId'] ?? 0) . ' · ' . PlanText::quoted($target['projectName'] ?? ''),
            'BudgetCheck workspace ' . (int)($target['workspaceId'] ?? 0) . ' · ' . PlanText::quoted($target['workspaceName'] ?? ''),
        ]);
    }

    public function detach(array $plan): string {
        $target = $plan['target']['before'] ?? [];
        return implode("\n", [
            'Detach relationship ' . (int)($target['linkId'] ?? 0),
            'Project ' . (int)($target['projectId'] ?? 0) . ' · BudgetCheck workspace ' . (int)($target['workspaceId'] ?? 0),
            'Reason · ' . PlanText::quoted($plan['after']['reason'] ?? ''),
        ]);
    }
}
