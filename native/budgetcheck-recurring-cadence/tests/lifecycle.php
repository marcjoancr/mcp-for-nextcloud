<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

use OCA\BudgetCheck\Service\AnalyticsService;
use OCA\BudgetCheck\Service\BudgetService;
use OCA\BudgetCheck\Service\CategoryService;
use OCA\BudgetCheck\Service\RecurringRuleService;
use OCA\BudgetCheck\Service\SnapshotService;
use OCA\BudgetCheck\Service\SummaryService;
use OCA\BudgetCheck\Service\TransactionService;
use OCA\BudgetCheck\Service\WorkspaceService;
use OCP\Server;

define('OC_CONSOLE', true);
chdir('/var/www/html');
require 'lib/base.php';

function check(bool $valid, string $test): void {
    if (!$valid) {
        fwrite(STDERR, $test . PHP_EOL);
        exit(1);
    }
}

function occ(string ...$arguments): string {
    $process = proc_open([PHP_BINARY, 'occ', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    check(is_resource($process), 'Could not start OCC');
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    check(proc_close($process) === 0, 'OCC failed');
    return $output;
}

try {
    $uid = 'audit-admin';
    Server::get(\OCP\App\IAppManager::class)->loadApp('budgetcheck');
    $workspaces = Server::get(WorkspaceService::class);
    $categories = Server::get(CategoryService::class);
    $rules = Server::get(RecurringRuleService::class);
    $transactions = Server::get(TransactionService::class);
    $snapshots = Server::get(SnapshotService::class);
    $workspace = $workspaces->createWorkspace($uid, [
        'name' => 'Synthetic recurring audit ' . bin2hex(random_bytes(5)),
        'type' => 'household', 'timezone' => 'Europe/Madrid', 'currencyCode' => 'EUR',
    ]);
    $workspaceId = (int)$workspace['id'];
    $category = $categories->create($workspaceId, $uid, ['name' => 'Recurring', 'type' => 'expense']);
    $category = $categories->loadForWorkspace($category['id'], $workspaceId);
    $definitions = [
        ['monthly', 1, '2026-01-31', '2026-02-28', '2026-03-31'],
        ['quarterly', 1, '2026-01-31', '2026-04-30', '2026-07-31'],
        ['yearly', 1, '2024-02-29', '2025-02-28', '2028-02-29'],
        ['custom_interval', 2, '2026-02-28', '2026-04-28', '2026-06-28'],
    ];
    $baseRule = ['direction' => 'expense', 'amountMinor' => 999, 'postingMode' => 'plan'];
    foreach ($definitions as [$frequency, $interval, $start, $firstDue, $through]) {
        $rule = $rules->create($workspaceId, $uid, [
            'title' => 'Cadence ' . $frequency, 'frequency' => $frequency,
            'intervalCount' => $interval, 'startDate' => $start,
        ] + $baseRule, $workspace, $category);
        $first = $rules->generate($rule['id'], $uid, $workspace, $transactions, $category, ['through' => $start]);
        check($first['nextDueDate'] === $firstDue, $frequency . ': first clamped due date is wrong');
        $ruleResult = $rules->generate($rule['id'], $uid, $workspace, $transactions, $category, ['through' => $through]);
        check($ruleResult['asPlanned'], $frequency . ': manual plan is not marked planned');
        $lastId = array_slice($ruleResult['transactionIds'], -1)[0];
        $last = $transactions->loadHydrated($lastId, $workspace['currencyCode']);
        check($last['bookingDate'] === $through, $frequency . ': anchor drifted to ' . $last['bookingDate']);
        check($last['isPlanned'], $frequency . ': planned transaction was recorded as effective');
    }

    $today = (new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    $makeRule = static function (string $title, string $mode) use ($rules, $workspaceId, $uid, $workspace, $category, $today, $baseRule): array {
        return $rules->create($workspaceId, $uid, [
            'title' => $title, 'frequency' => 'monthly', 'startDate' => $today, 'postingMode' => $mode,
        ] + $baseRule, $workspace, $category);
    };
    $book = $makeRule('Cron booked', 'book');
    $plan = $makeRule('Cron planned', 'plan');
    $paused = $makeRule('Cron paused', 'book');
    $rules->update($paused['id'], $uid, ['isActive' => false], $workspace);

    $jobs = json_decode(occ('background-job:list', '--class=OCA\\BudgetCheck\\BackgroundJob\\RecurringDueJob', '--output=json'), true, flags: JSON_THROW_ON_ERROR);
    check(count($jobs) === 1, 'The hourly BudgetCheck job is missing');
    occ('background-job:execute', (string)$jobs[0]['id'], '--force-execute');
    $bookTransactions = $transactions->listForWorkspace($workspaceId, $uid, ['from' => $today, 'to' => $today, 'limit' => 100], $workspace);
    check(count($bookTransactions['items']) === 1 && !$bookTransactions['items'][0]['isPlanned'], 'The native background job did not book the due rule');
    check($rules->loadHydrated($book['id'], $workspace['currencyCode'])['nextDueDate'] > $today, 'Cron left a booked rule due');
    check($rules->loadHydrated($plan['id'], $workspace['currencyCode'])['nextDueDate'] === $today, 'Cron advanced a planned rule');
    check(!$rules->loadHydrated($paused['id'], $workspace['currencyCode'])['isActive'], 'Cron reactivated a paused rule');
    occ('background-job:execute', (string)$jobs[0]['id'], '--force-execute');
    $bookTransactions = $transactions->listForWorkspace($workspaceId, $uid, ['from' => $today, 'to' => $today, 'limit' => 100], $workspace);
    check(count($bookTransactions['items']) === 1, 'Second job execution booked duplicate rows');

    $rules->update($paused['id'], $uid, ['isActive' => true], $workspace);
    check($rules->processDueBookRules($transactions, $categories, $workspaces)['generated'] === 1, 'Reactivated rule did not resume');
    $blocked = $rules->generateDue($plan['id'], $uid, $workspace, $transactions, $category, true);
    check($blocked['count'] === 0, 'Book-only path materialized a rule after it changed to plan mode');
    $month = substr($today, 0, 7);
    Server::get(BudgetService::class)->bulkUpsert($workspaceId, $uid, $month, [
        ['categoryId' => $category['id'], 'plannedMinor' => 5000],
    ], $workspace);
    $summaries = Server::get(SummaryService::class);
    $analytics = Server::get(AnalyticsService::class);
    $baseline = $summaries->household($workspaceId, $uid, $month)['budget']['actualTotal']['minor'];
    check($baseline > 0, 'Fixture lacks booked spending in its budget category');
    $planned = $rules->generateDue($plan['id'], $uid, $workspace, $transactions, $category);
    check($planned['count'] === 1 && $planned['asPlanned'], 'Explicit materialization did not create a plan');
    $forecast = $analytics->monthForecast($workspaceId, $uid);
    check($forecast['budget']['plannedTotal']['minor'] === 5000, 'Forecast lost the native target');
    check($forecast['mtd']['expense']['minor'] === $baseline, 'Forecast treated a planned payment as paid');
    check($summaries->household($workspaceId, $uid, $month)['budget']['actualTotal']['minor'] === $baseline, 'Budget includes a planned payment as actual');
    $promoted = $transactions->promotePlannedRecurringOccurrence($workspaceId, $uid, $plan['id'], $today, $workspace['currencyCode']);
    check($promoted !== null && !$promoted['isPlanned'] && $promoted['id'] === $planned['transactionIds'][0], 'Confirmation did not reuse the planned transaction');
    check($transactions->promotePlannedRecurringOccurrence($workspaceId, $uid, $plan['id'], $today, $workspace['currencyCode']) === null, 'Repeat confirmation created another booking');

    $booked = $summaries->household($workspaceId, $uid, $month)['budget'];
    check($booked['actualTotal']['minor'] === $baseline + 999, 'Budget did not count the newly confirmed expense exactly once');
    check($booked['remaining']['minor'] === 5000 - $baseline - 999, 'Native target remaining balance is wrong');
    check($analytics->monthForecast($workspaceId, $uid)['mtd']['expense']['minor'] === $baseline + 999, 'Forecast did not use the confirmed spending');

    $closedRule = $makeRule('Closed month', 'book');
    $snapshots->close($workspaceId, $uid, substr($today, 0, 7));
    $sweep = $rules->processDueBookRules($transactions, $categories, $workspaces);
    check($sweep['generated'] === 0 && $sweep['skipped'] >= 1, 'Cron booked a transaction in a closed month');
    check($rules->loadHydrated($closedRule['id'], $workspace['currencyCode'])['nextDueDate'] > $today, 'Cron did not advance beyond the closed occurrence');
    $earlierZone = 'Pacific/Honolulu';
    $laterZone = 'Pacific/Kiritimati';
    $laterDate = (new DateTimeImmutable('today', new DateTimeZone($laterZone)))->format('Y-m-d');
    $timezoneWorkspace = $workspaces->createWorkspace($uid, [
        'name' => 'Synthetic time zone ' . bin2hex(random_bytes(5)),
        'type' => 'household', 'timezone' => $earlierZone, 'currencyCode' => 'EUR',
    ]);
    $timezoneId = (int)$timezoneWorkspace['id'];
    $timezoneCategory = $categories->create($timezoneId, $uid, ['name' => 'Time zone example', 'type' => 'expense']);
    $timezoneRule = $rules->create($timezoneId, $uid, [
        'title' => 'Change local date', 'frequency' => 'monthly', 'startDate' => $laterDate, 'postingMode' => 'book',
    ] + $baseRule, $timezoneWorkspace, $categories->loadForWorkspace($timezoneCategory['id'], $timezoneId));
    check($rules->processDueBookRules($transactions, $categories, $workspaces)['generated'] === 0, 'Cron ignored the earlier workspace date');
    $workspaces->updateWorkspace($timezoneId, $uid, ['timezone' => $laterZone]);
    check($rules->processDueBookRules($transactions, $categories, $workspaces)['generated'] === 1, 'Cron ignored a changed workspace time zone');
    check($rules->loadHydrated($timezoneRule['id'], 'EUR')['nextDueDate'] > $laterDate, 'Cron did not advance after the time-zone change');
    echo "Recurring cadences, cron, plan promotion, budget totals, forecast, closed month and time zone OK\n";
} catch (\Throwable $failure) {
    fwrite(STDERR, $failure->getMessage() . PHP_EOL);
    exit(1);
}
