<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

final class BudgetCheckReader {
    private const WORKSPACE_FIELDS = ['id', 'name', 'type', 'role', 'currencyCode', 'currencyDecimals', 'isActive', 'isClosed'];
    private const TRANSACTION_FIELDS = ['id', 'categoryId', 'bookingDate', 'direction', 'amount', 'title', 'version', 'isPlanned', 'bookingStatusId'];

    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
    ) {}

    public function listWorkspaces(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        [$limit, $offset] = self::page($arguments);
        $workspaces = array_filter(
            $this->native->workspaces()->listForUser($uid),
            static fn (array $row): bool => isset($row['role']),
        );
        return [
            'workspaces' => array_values(array_map(
                static fn (array $row): array => self::select($row, self::WORKSPACE_FIELDS),
                array_slice($workspaces, $offset, $limit),
            )),
            'total' => count($workspaces),
            'offset' => $offset,
        ];
    }

    public function listCategories(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        try {
            $workspace = $this->native->workspaces()->getForUser($workspaceId, $uid);
            $categories = $this->native->categories()->listForWorkspace($workspaceId, $uid);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return [
            'workspaceId' => $workspaceId,
            'categories' => array_map(
                static fn (array $category): array => self::select($category, [
                    'id', 'workspaceId', 'name', 'type', 'groupKey', 'isSpecial',
                    'isSavingsTransfer', 'taxHandlingMode', 'isActive',
                ]),
                $categories,
            ),
            'currencyCode' => $workspace['currencyCode'] ?? null,
        ];
    }

    public function listRecurringRules(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        [$limit, $offset] = self::page($arguments);
        try {
            $workspace = $this->native->workspaces()->getForUser($workspaceId, $uid);
            $rules = $this->native->recurringRules()->listForWorkspace($workspaceId, $uid, $workspace['currencyCode']);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return [
            'workspaceId' => $workspaceId,
            'currencyCode' => $workspace['currencyCode'],
            'rules' => array_map(
                static fn (array $rule): array => self::select($rule, [
                    'id', 'categoryId', 'direction', 'title', 'amount',
                    'frequency', 'intervalCount', 'startDate', 'endDate', 'nextDueDate',
                    'postingMode', 'isActive',
                ]),
                array_slice($rules, $offset, $limit),
            ),
            'total' => count($rules),
            'offset' => $offset,
        ];
    }

    public function listTransactions(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        $from = self::date($arguments['from']);
        $to = self::date($arguments['to']);
        if ($to < $from || $to > $from->add(new \DateInterval('P1Y'))) {
            throw new \InvalidArgumentException('Use an ordered transaction period of up to one year.');
        }
        $workspaceId = $arguments['workspaceId'];
        [$limit, $offset] = self::page($arguments);
        try {
            $workspace = $this->native->workspaces()->getForUser($workspaceId, $uid);
            $result = $this->native->transactions()->listForWorkspace($workspaceId, $uid, [
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
                'limit' => $limit,
                'offset' => $offset,
            ], $workspace);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return [
            'workspaceId' => $workspaceId,
            'window' => $result['window'],
            'transactions' => array_map(static fn (array $row): array => self::select($row, self::TRANSACTION_FIELDS), $result['items']),
            'total' => $result['total'],
            'offset' => $offset,
        ];
    }

    public function readMonthlySummary(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = $arguments['workspaceId'];
        $month = self::date($arguments['yearMonth'] . '-01')->format('Y-m');
        try {
            $summary = $this->native->summaries()->household($workspaceId, $uid, $month);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\WorkspaceTypeMismatchException')) {
                throw new \InvalidArgumentException('Monthly summaries require a household workspace.');
            }
            throw $failure;
        }
        return [
            'workspace' => self::select($summary['workspace'], self::WORKSPACE_FIELDS),
            'yearMonth' => $month,
            'isClosed' => $summary['isClosed'],
            'totals' => self::select($summary['totals'], ['income', 'expense', 'netResult']),
            'budget' => self::select($summary['budget'], ['plannedTotal', 'actualTotal', 'remaining']),
        ];
    }

    public function readForecast(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        try {
            // Native AnalyticsService enforces household type and workspace ACL.
            $forecast = $this->native->analytics()->monthForecast($workspaceId, $uid);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\WorkspaceTypeMismatchException')) {
                throw new \InvalidArgumentException('Monthly forecasts require a household workspace.');
            }
            throw $failure;
        }
        return [
            'workspaceId' => $workspaceId,
            'yearMonth' => $forecast['yearMonth'],
            'elapsedDays' => $forecast['elapsedDays'],
            'daysInMonth' => $forecast['daysInMonth'],
            'mtd' => $forecast['mtd'],
            'scheduledRemainder' => $forecast['scheduledRemainder'],
            'projected' => $forecast['projected'],
            'budget' => $forecast['budget'],
            'method' => $forecast['method'],
            'dataSufficient' => $forecast['dataSufficient'],
        ];
    }

    public function readProjectSummary(array $arguments, string $uid): array {
        $this->access->requireAppAccess($uid);
        $workspaceId = (int)$arguments['workspaceId'];
        $month = isset($arguments['yearMonth']) ? self::date((string)$arguments['yearMonth'] . '-01')->format('Y-m') : null;
        try {
            // This summarizes only a BudgetCheck project workspace. There is no native ProjectCheck link ID.
            $summary = $this->native->summaries()->projectPeriod($workspaceId, $uid, $month);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\WorkspaceTypeMismatchException')) {
                throw new \InvalidArgumentException('Project summaries require a project workspace.');
            }
            throw $failure;
        }
        return [
            'workspace' => self::select($summary['workspace'], ['id', 'name', 'type', 'role', 'currencyCode', 'projectStartDate', 'projectEndDate', 'projectTotalCapMinor']),
            'yearMonth' => $summary['yearMonth'],
            'window' => $summary['window'],
            'monthLedger' => $summary['monthLedger'],
            'totals' => $summary['totals'],
            'allTime' => $summary['allTime'],
            'warnings' => $summary['warnings'],
        ];
    }

    private static function date(string $value): \DateTimeImmutable {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 1) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM-DD date.');
        }
        return $date;
    }

    /** @return array{int,int} */
    private static function page(array $arguments): array {
        return [max(1, min(100, (int)($arguments['limit'] ?? 50))), max(0, min(10000, (int)($arguments['offset'] ?? 0)))];
    }

    private static function select(array $record, array $fields): array {
        return array_intersect_key($record, array_flip($fields));
    }
}
