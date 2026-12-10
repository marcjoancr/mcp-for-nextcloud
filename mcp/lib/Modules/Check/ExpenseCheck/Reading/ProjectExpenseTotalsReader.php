<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;

/** Reads ExpenseCheck's aggregate-only project totals after both app ACLs pass. */
final class ProjectExpenseTotalsReader {
    public function __construct(
        private ExpenseCheckAccess $expenseAccess,
        private ProjectCheckAccess $projectAccess,
        private ExpenseCheckNativeServices $native,
    ) {}

    public function read(array $arguments, string $uid): array {
        $this->expenseAccess->assertAppAccess($uid);
        $projectId = $arguments['projectId'] ?? null;
        if (!is_int($projectId) || $projectId < 1) {
            throw new \InvalidArgumentException('A positive accessible ProjectCheck project ID is required.');
        }

        $from = $arguments['from'] ?? null;
        $to = $arguments['to'] ?? null;
        if (($from !== null && (!is_string($from) || !self::isIsoDate($from)))
            || ($to !== null && (!is_string($to) || !self::isIsoDate($to)))) {
            throw new \InvalidArgumentException('Expense totals dates must be valid YYYY-MM-DD calendar dates.');
        }
        if ($from !== null && $to !== null && $from > $to) {
            throw new \InvalidArgumentException('The from date must be before or equal to the to date.');
        }

        $project = $this->projectAccess->project($uid, $projectId);
        if ((int)$project->getId() !== $projectId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        try {
            $facade = $this->native->projectTotals();
            if (!defined($facade::class . '::FACADE_VERSION')
                || (int)constant($facade::class . '::FACADE_VERSION') < 1
                || !method_exists($facade, 'totalsForProject')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $rows = $facade->totalsForProject($projectId, $from, $to);
        } catch (ToolFailure $failure) {
            throw $failure;
        } catch (\Throwable) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        $items = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (!is_array($row)
                || (int)($row['pc_project_id'] ?? 0) !== $projectId
                || !is_string($row['period'] ?? null)
                || !is_int($row['approved_total_minor'] ?? null)
                || !is_string($row['currency'] ?? null)
                || preg_match('/^[A-Z]{3}$/', $row['currency']) !== 1) {
                continue;
            }
            $items[] = [
                'projectId' => $projectId,
                'period' => $row['period'],
                'approvedTotalMinor' => $row['approved_total_minor'],
                'currency' => $row['currency'],
            ];
        }
        return ['items' => $items];
    }

    private static function isIsoDate(string $value): bool {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $errors = \DateTimeImmutable::getLastErrors();
        return $date !== false
            && $date->format('Y-m-d') === $value
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0));
    }
}
