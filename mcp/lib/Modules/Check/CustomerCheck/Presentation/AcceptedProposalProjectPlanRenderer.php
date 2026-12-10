<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CustomerCheck\Presentation;

use OCA\Mcp\Mcp\Confirmation\PlanText;

final class AcceptedProposalProjectPlanRenderer {
    public static function render(string $tool, array $plan): string {
        $target = $plan['target'] ?? [];
        $project = $target['project'] ?? [];
        $projectLabel = 'ProjectCheck project #' . (int)($project['id'] ?? 0) . ' · ' . PlanText::quoted($project['name'] ?? '');
        if ($tool === 'customercheck_detach_accepted_proposal_project') {
            return implode("\n", ['Detach proposal project link #' . (int)($target['linkId'] ?? 0), $projectLabel,
                'Reason · ' . PlanText::quoted($target['reason'] ?? ''), 'The original acceptance and project are preserved.']);
        }
        return implode("\n", ['Link the accepted proposal to an existing project', $projectLabel,
            'Proposal #' . (int)($target['proposalId'] ?? 0) . ' · revision ' . (int)($target['revision'] ?? 0),
            'Acceptance #' . (int)($target['acceptanceId'] ?? 0) . ' · ProjectCheck customer #' . (int)($target['pcCustomerId'] ?? 0)]);
    }
}
