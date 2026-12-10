<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Presentation;

use OCP\IURLGenerator;

final class WorkspaceRecord {
    private const FIELDS = [
        'id', 'name', 'type', 'role', 'isActive', 'isClosed', 'currencyCode', 'currencyDecimals',
        'timezone', 'privacyMode', 'fiscalYearStartMonth', 'primaryPlanningYear', 'taxModeEnabled',
        'taxBudgetBasis', 'overspendThresholdMinor', 'autoCopyBudgetsFromPreviousMonth',
        'includeSpecialsInTotalsDefault', 'generatePlannedFromBudgetsDefault', 'defaultSavingsTargetMode',
        'defaultSavingsTargetPercentBp', 'defaultSavingsTargetMinor', 'projectStartDate', 'projectEndDate',
        'billingStartDate', 'billingEndDate', 'projectTotalCapMinor', 'defaultVatRateBp',
    ];

    public function __construct(private IURLGenerator $urls) {}

    public function build(array $workspace): array {
        $manager = $workspace['role'] === 'manager';
        $scope = ['workspaceId' => (int)$workspace['id']];
        $url = $manager
            ? $this->urls->linkToRouteAbsolute('budgetcheck.page.settingsSection', $scope + ['section' => 'workspace'])
            : $this->urls->linkToRouteAbsolute('budgetcheck.page.settings', $scope);
        return array_intersect_key($workspace, array_flip(self::FIELDS)) + [
            'revision' => $workspace['updatedAt'] ?? null,
            'allowedActions' => $manager ? ['read', 'update'] : ['read'],
            'canManagePrivacy' => ($workspace['capabilities']['canManagePrivacy'] ?? false) === true,
            'url' => $url,
        ];
    }
}
