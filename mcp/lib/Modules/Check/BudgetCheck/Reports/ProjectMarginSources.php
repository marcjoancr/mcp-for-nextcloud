<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\Access\CheckWriteGrants;
use OCA\Mcp\Modules\Check\ProjectCheck\Reading\ProjectCheckReader;
use OCA\Mcp\Modules\Check\ProjectCheck\Tools\ListProjectTimeEntries;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;

final class ProjectMarginSources {
    private const PAGE = 100;
    private const MAX_ROWS = 1000;

    public function __construct(
        private CheckSourceReader $source,
        private ProjectCheckReader $projects,
        private CheckWriteGrants $grants,
    ) {}

    public function capture(array $link, array $budget, string $uid): array {
        $period = $budget['window'];
        $workspace = ['workspaceId' => $link['workspaceId']];
        $project = ['projectId' => $link['projectId']];
        $ledger = $this->ledger($workspace + $period, $uid);
        $hours = $this->hours($project + $period, $uid);
        $currency = $budget['workspace']['currencyCode'];
        $totals = ProjectPeriodResult::read($budget['totals'], $currency, count($ledger));
        if ($totals['status'] === 'inconsistent_booked_totals') {
            throw new \InvalidArgumentException('The project has inconsistent native booked totals.');
        }
        return $workspace + $project + [
            'linkId' => $link['id'], 'linkRevision' => $link['revision'],
            'window' => $period, 'currencyCode' => $currency, 'taxBasis' => $totals['taxBasis'],
            'incomeMinor' => $totals['income']['minor'] ?? 0, 'expenseMinor' => $totals['expense']['minor'] ?? 0,
            'ledger' => $ledger, 'hours' => $hours,
        ];
    }

    private function ledger(array $args, string $uid): array {
        $offset = 0;
        $total = null;
        $rows = [];
        do {
            $page = $this->required('budgetcheck_list_transactions',
                $args + ['isPlanned' => false, 'limit' => self::PAGE, 'offset' => $offset], $uid);
            $total ??= $page['total'];
            if ($total > self::MAX_ROWS) {
                throw new \InvalidArgumentException('This period exceeds the supported review size for booked entries.');
            }
            if ($page['total'] !== $total) {
                throw new \InvalidArgumentException('The booked entries changed during review.');
            }
            $rows = [...$rows, ...$page['transactions']];
            $offset += self::PAGE;
        } while ($offset < $total);
        if (count($rows) !== $total) {
            throw new \InvalidArgumentException('Complete booked entry coverage is required.');
        }
        return $rows;
    }

    private function hours(array $args, string $uid): array {
        if (!$this->grants->allows(ListProjectTimeEntries::definition()->toArray(), $uid)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $this->projects->readTeamTimeEvidence($args, $uid, self::MAX_ROWS);
    }

    private function required(string $name, array $args, string $uid): array {
        $result = $this->source->read($name, $args, $uid);
        if ($result === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $result;
    }
}
