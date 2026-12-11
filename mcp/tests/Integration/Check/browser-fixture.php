<?php
/* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later */
declare(strict_types=1);

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Access\Policy\Transactions\PolicyTransaction;
use OCA\Mcp\Db\ToolGrantsMapper;
use OCA\Mcp\Mcp\Tools\ToolRegistry;
use OCA\Mcp\Tests\Integration\Support\Http;
use OCA\Mcp\Tests\Integration\Support\LoginFactory;
use OCA\Mcp\Tests\Integration\Support\McpClient;
use OCP\Files\IRootFolder;
use OCP\Server;

if (getenv('MCP_CHECK_DISPOSABLE') !== '1') {
    throw new RuntimeException('An isolated fixture is required.');
}
define('OC_CONSOLE', true);
chdir('/var/www/html');
require 'lib/base.php';

set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, $failure->getMessage() . PHP_EOL);
    exit(1);
});

foreach (['Credential', 'Http', 'LoginFactory', 'McpClient', 'ToolReply'] as $support) {
    require __DIR__ . '/check-support/' . $support . '.php';
}
require __DIR__ . '/transaction-import-fixture.php';
require __DIR__ . '/specialist-fixture.php';
require __DIR__ . '/reimbursement-fixture.php';

function check(bool $valid, string $test): void {
    if (!$valid) {
        throw new RuntimeException($test);
    }
}

function readTool(McpClient $client, string $name, array $arguments = []): array {
    $reply = $client->tool($name, $arguments);
    check($reply->ok(), $name . ' ' . $reply->describe());
    return $reply->structured() ?: $reply->json();
}

function writeTool(McpClient $client, string $name, array $arguments, bool $expectReplay = false): array {
    $plan = readTool($client, $name, $arguments);
    check(($plan['requiresConfirmation'] ?? false) === true, $name . ' did not ask for confirmation');
    $confirmed = $arguments + [
        'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
    ];
    $result = readTool($client, $name, $confirmed);
    check(($result['operation']['state'] ?? false) === 'succeeded', $name . ' did not report success');
    if ($expectReplay) {
        $replay = readTool($client, $name, $confirmed);
        check(($replay['operation']['replayed'] ?? false) === true
            && $replay['operation']['resource_refs'] === $result['operation']['resource_refs'], $name . ' did not replay the same native identities.');
    }
    return $result;
}

function seed(McpClient $client, string $test, string $uid): array {
    switch ($test) {
        case 'budgetcheck':
            $workspace = writeTool($client, 'budgetcheck_create_workspace', [
                'name' => 'Browser ledger', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
            ])['workspace']['id'];
            $category = writeTool($client, 'budgetcheck_create_category', [
                'workspaceId' => $workspace, 'name' => 'Browser supplies', 'type' => 'expense',
            ])['category']['id'];
            $date = date('Y-m-d');
            $transaction = writeTool($client, 'budgetcheck_create_transaction', [
                'workspaceId' => $workspace, 'categoryId' => $category, 'bookingDate' => $date,
                'direction' => 'expense', 'amountMinor' => 1250, 'title' => 'Fixture stationery',
            ])['transactionId'];
            writeTool($client, 'budgetcheck_update_transaction', [
                'workspaceId' => $workspace, 'transactionId' => $transaction,
                'version' => 1, 'externalRef' => 'BROWSER-INVOICE-451',
            ]);
            $source = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('browser-receipt-original.txt', 'Synthetic receipt');
            $receipt = writeTool($client, 'budgetcheck_attach_transaction_receipt', [
                'workspaceId' => $workspace, 'transactionId' => $transaction, 'fileId' => $source->getId(),
            ])['receipt']['id'];
            $range = ['workspaceId' => $workspace, 'from' => $date, 'to' => $date];
            foreach ([['externalRef' => 'BROWSER-INVOICE-451'], ['receiptId' => $receipt], ['isPlanned' => false]] as $filter) {
                $filtered = readTool($client, 'budgetcheck_list_transactions', $range + $filter);
                check($filtered['total'] === 1 && array_column($filtered['transactions'], 'id') === [$transaction],
                    'BudgetCheck ledger filter selected an unexpected transaction.');
            }
            foreach ([['externalRef' => 'BROWSER-INVOICE-451-not-equal'], ['isPlanned' => true]] as $filter) {
                $filtered = readTool($client, 'budgetcheck_list_transactions', $range + $filter);
                check($filtered['total'] === 0 && $filtered['transactions'] === [], 'BudgetCheck ledger filter returned an unfiltered count.');
            }
            $policy = Server::get(GrantPolicy::class);
            $policy->setGrant($uid, 'files', 'read', false);
            check(!$client->tool('budgetcheck_list_transactions', $range + ['receiptId' => $receipt])->ok(),
                'A receipt filter leaked a match after the Files grant was removed.');
            $policy->setGrant($uid, 'files', 'read', true);
            return ['workspace' => $workspace, 'date' => $date, 'id' => $transaction, 'receiptId' => $receipt];
        case 'projectcheck':
            $customer = writeTool($client, 'projectcheck_create_customer', ['name' => 'Browser customer'])['customer']['id'];
            $project = writeTool($client, 'projectcheck_create_project', [
                'customerId' => $customer, 'name' => 'Initial delivery', 'description' => 'Initial project summary',
                'totalBudget' => 2500, 'hourlyRate' => 125, 'costRateMode' => 'project',
            ])['project']['id'];
            $newCustomer = writeTool($client, 'projectcheck_create_customer', ['name' => 'Updated browser customer'])['customer']['id'];
            $updated = writeTool($client, 'projectcheck_update_project', [
                'projectId' => $project, 'name' => 'Fixture delivery', 'description' => 'Fixture project summary',
                'customerId' => $newCustomer, 'priority' => 'High', 'tags' => 'rehearsal',
            ], true)['project'];
            check($updated['id'] === $project && $updated['name'] === 'Fixture delivery' && $updated['customer']['id'] === $newCustomer,
                'ProjectCheck did not edit the existing native project and customer reference.');
            $read = readTool($client, 'projectcheck_read_project', ['projectId' => $project])['project'];
            check($read['id'] === $project && $read['description'] === 'Fixture project summary' && $read['priority'] === 'High',
                'Confirmed project edits are absent from MCP readback.');
            return ['id' => $project, 'url' => $read['url'], 'customerId' => $newCustomer];
        case 'contractcheck':
            $contract = writeTool($client, 'contractcheck_create_contract_draft', [
                'title' => 'Fixture contract', 'type' => 'service', 'endDate' => '2027-12-01',
                'noticeValue' => 30, 'noticeUnit' => 'days',
            ]);
            return ['id' => $contract['contract']['id']];
        case 'inventorycheck':
            $location = writeTool($client, 'inventorycheck_create_location', [
                'code' => 'BROWSER-SHELF', 'name' => 'Browser shelf', 'kind' => 'warehouse',
            ])['id'];
            $item = writeTool($client, 'inventorycheck_create_item', [
                'sku' => 'BROWSER-CABLE', 'name' => 'Fixture cable', 'uom' => 'each',
            ])['id'];
            $movement = writeTool($client, 'inventorycheck_post_stock_movement', [
                'itemId' => $item, 'locationId' => $location, 'direction' => 'receive', 'quantity' => 7,
            ])['movementId'];
            return ['id' => $item, 'location' => $location, 'movementId' => $movement];
    }
    throw new InvalidArgumentException('Unknown Check fixture');
}

function verify(McpClient $client, string $test, array $fixture): void {
    $id = $fixture['id'];
    switch ($test) {
        case 'budgetcheck':
            $ledger = readTool($client, 'budgetcheck_list_transactions', [
                'workspaceId' => $fixture['workspace'], 'from' => $fixture['date'], 'to' => $fixture['date'],
                'includeReceipts' => true, 'receiptId' => $fixture['uploadId'],
            ]);
            $row = array_column($ledger['transactions'], null, 'id')[$id];
            check($row['title'] === 'Edited through BudgetCheck', 'MCP ledger did not read the edited transaction.');
            $receipts = array_column($row['receipts'], null, 'id');
            check(isset($receipts[$fixture['receiptId']]), 'MCP lost the original reference.');
            check($receipts[$fixture['uploadId']]['name'] === 'browser-native-receipt.pdf', 'MCP did not read the native upload.');
            break;
        case 'projectcheck':
            $row = readTool($client, 'projectcheck_read_project', ['projectId' => $id])['project'];
            check($row['id'] === $id && $row['name'] === 'Edited through ProjectCheck', 'MCP did not read the edited project.');
            check($row['description'] === 'Project summary changed through the browser', 'MCP did not read the edited project description.');
            check($row['customer']['id'] === $fixture['customerId'], 'Editing the project form lost the native customer association.');
            break;
        case 'contractcheck':
            $row = readTool($client, 'contractcheck_read_contract', ['id' => $id])['contract'];
            check($row['id'] === $id && $row['title'] === 'Edited through ContractCheck', 'MCP did not read the edited contract.');
            break;
        case 'inventorycheck':
            $scope = ['itemId' => $id, 'locationId' => $fixture['location']];
            $balances = readTool($client, 'inventorycheck_list_balances', $scope)['items'];
            check(count($balances) === 1 && (float)$balances[0]['qty'] === 9.0, 'MCP balance does not include the browser receipt.');
            $history = readTool($client, 'inventorycheck_list_movement_history', $scope);
            $movements = array_column($history['items'], null, 'id');
            check(isset($movements[$fixture['movementId']], $movements[$fixture['browserMovementId']]), 'MCP history did not read the same movement.');
            break;
        default:
            throw new InvalidArgumentException('Unknown Check fixture');
    }
}

function verifyBudgetSettings(McpClient $client): void {
    $status = readTool($client, 'mcp_status');
    check(($status['check']['budgetcheck']['budgetcheck_manage_targets']['state'] ?? null) === 'available',
        'MCP Status did not report the effective native budget target capability.');
    $id = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Configuration rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $id];
    $read = readTool($client, 'budgetcheck_read_workspace', $scope)['workspace'];
    check($read['id'] === $id && $read['timezone'] === 'Europe/Madrid' && $read['revision'] !== null, 'Workspace configuration read differs.');
    $updated = writeTool($client, 'budgetcheck_update_workspace', $scope + ['name' => 'Configuration verified', 'timezone' => 'Europe/Paris']);
    $workspace = Server::get(\OCA\BudgetCheck\Service\WorkspaceService::class)->getForUser($id, $client->uid());
    check($updated['workspace']['id'] === $id && $workspace['name'] === 'Configuration verified'
        && $workspace['timezone'] === 'Europe/Paris', 'Workspace settings did not reach the native service.');

    $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Historical category', 'type' => 'expense'])['category']['id'];
    $date = date('Y-m-d');
    $movement = writeTool($client, 'budgetcheck_create_transaction', $scope + [
        'categoryId' => $category, 'bookingDate' => $date, 'direction' => 'expense', 'amountMinor' => 1300, 'title' => 'Booked before deactivation',
    ])['transactionId'];
    writeTool($client, 'budgetcheck_update_category', $scope + ['categoryId' => $category, 'name' => 'Renamed before deactivation']);
    writeTool($client, 'budgetcheck_deactivate_category', $scope + ['categoryId' => $category]);
    $rows = readTool($client, 'budgetcheck_list_categories', $scope + ['includeInactive' => true])['categories'];
    $archived = array_column($rows, null, 'id')[$category];
    check($archived['name'] === 'Renamed before deactivation' && $archived['isActive'] === false, 'Historical category did not retain the same identity.');
    $ledger = readTool($client, 'budgetcheck_list_transactions', $scope + ['from' => $date, 'to' => $date])['transactions'];
    check((array_column($ledger, null, 'id')[$movement]['categoryId'] ?? null) === $category, 'Deactivation removed or changed a booked movement.');
    echo "BudgetCheck workspace settings, category update and deactivation preserved native identities and booked history.\n";

    $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Budget target category', 'type' => 'expense'])['category']['id'];
    $defaultRows = [['categoryId' => $category, 'plannedMinor' => 5000]];
    writeTool($client, 'budgetcheck_manage_targets', $scope + ['targets' => $defaultRows]);
    $defaults = readTool($client, 'budgetcheck_read_budget_targets', $scope)['targets'];
    check($defaults[0]['planned']['minor'] === 5000, 'Default target was not persisted.');

    $month = $scope + ['yearMonth' => date('Y-m')];
    $manual = writeTool($client, 'budgetcheck_manage_targets', $month + [
        'targets' => [['categoryId' => $category, 'plannedMinor' => 6500]],
    ])['changes'][0]['target'];
    $copy = $month + ['copyDefaults' => true];
    $plan = readTool($client, 'budgetcheck_manage_targets', $copy);
    check($plan['changes'] === [], 'Copying defaults would overwrite a manual target without permission.');
    $replaced = writeTool($client, 'budgetcheck_manage_targets', $copy + ['replaceExisting' => true])['changes'][0]['target'];
    check($replaced['id'] === $manual['id'] && $replaced['planned']['minor'] === 5000, 'Copy did not alter the same native monthly target.');
    $nativeTargets = Server::get(\OCA\BudgetCheck\Service\BudgetService::class)
        ->listForMonth($id, $client->uid(), $month['yearMonth'], 'EUR');
    check($nativeTargets[0]['id'] === $manual['id'] && $nativeTargets[0]['planned']['minor'] === 5000, 'Native targets and MCP differ.');
    writeTool($client, 'budgetcheck_manage_targets', $month + ['targets' => [['categoryId' => $category, 'plannedMinor' => 0]]]);
    check(readTool($client, 'budgetcheck_read_budget_targets', $month)['targets'] === [], 'Removing the target left a native row.');
    echo "BudgetCheck default target, monthly update, preview without overwrite, copy and removal verified.\n";
    verifyBudgetMovements($client, $id, $category, $date);
    verifyBudgetRecurring($client, $id);
    echo "BudgetCheck recurring income, promotion, and precise occurrence history verified.\n";
}

function verifyBudgetMovements(McpClient $client, int $workspaceId, int $category, string $date): void {
    $scope = ['workspaceId' => $workspaceId];
    $id = writeTool($client, 'budgetcheck_create_transaction', $scope + [
        'categoryId' => $category, 'bookingDate' => $date, 'direction' => 'expense', 'amountMinor' => 1350,
        'title' => 'Browser fixture movement',
    ])['transactionId'];
    $transaction = $scope + ['transactionId' => $id];

    $version = readTool($client, 'budgetcheck_read_transaction', $transaction)['transaction']['version'];
    writeTool($client, 'budgetcheck_update_transaction', $transaction + [
        'version' => $version, 'isSpecial' => true, 'externalRef' => 'FIXTURE-EXACT-001', 'payeeName' => 'Synthetic supplier',
    ]);
    $read = readTool($client, 'budgetcheck_read_transaction', $transaction)['transaction'];
    check($read['id'] === $id && $read['externalRef'] === 'FIXTURE-EXACT-001' && $read['isSpecial'] === true && $read['isPlanned'] === false,
        'MCP movement read lost a native field or ledger state.');
    $rows = readTool($client, 'budgetcheck_list_transactions', $scope + [
        'from' => $date, 'to' => $date, 'isSpecial' => true, 'categoryId' => $category, 'q' => 'Synthetic supplier',
    ])['transactions'];
    check(array_column($rows, 'id') === [$id], 'Native movement filters did not select the same ID.');

    $source = Server::get(IRootFolder::class)->getUserFolder($client->uid())->newFile('unlink-fixture.txt', 'Synthetic source survives');
    $receiptId = writeTool($client, 'budgetcheck_attach_transaction_receipt', $transaction + ['fileId' => $source->getId()])['receipt']['id'];
    $links = readTool($client, 'budgetcheck_list_transaction_receipts', $transaction)['receipts'];
    check(array_column($links, 'id') === [$receiptId], 'Receipt read did not return the same reference.');
    writeTool($client, 'budgetcheck_remove_transaction_receipt', $transaction + ['receiptId' => $receiptId], true);
    check(readTool($client, 'budgetcheck_list_transaction_receipts', $transaction)['receipts'] === []
        && $source->getContent() === 'Synthetic source survives', 'Unlink modified or removed the original file.');

    writeTool($client, 'budgetcheck_delete_transaction', $transaction + ['version' => $read['version']], true);
    check(!$client->tool('budgetcheck_read_transaction', $transaction)->ok(), 'A removed transaction remained visible through MCP.');
    echo "BudgetCheck native movement read, precise filters, correction, receipt unlink and replayable removal verified.\n";
}

function verifyBudgetRecurring(McpClient $client, int $workspaceId): array {
    $scope = ['workspaceId' => $workspaceId];
    $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Fixture income', 'type' => 'income'])['category']['id'];
    $created = writeTool($client, 'budgetcheck_create_recurring_income', $scope + [
        'categoryId' => $category, 'title' => 'Synthetic subscription', 'amountMinor' => 35000,
        'frequency' => 'monthly', 'startDate' => '2028-01-31', 'postingMode' => 'plan',
    ], true)['rule'];
    $rule = $scope + ['ruleId' => $created['id']];
    $through = $rule + ['through' => '2028-03-31'];
    $preview = readTool($client, 'budgetcheck_preview_recurring_occurrences', $through);
    check(array_column($preview['occurrences'], 'date') === ['2028-01-31', '2028-02-29', '2028-03-31'],
        'Month-end recurrence lost its anchor in a leap year.');
    check(array_unique(array_column($preview['occurrences'], 'status')) === ['pending'], 'Read preview wrote an occurrence.');
    $result = writeTool($client, 'budgetcheck_materialize_recurring_occurrences', $through, true)['materialization'];
    check($result['appliedCount'] === 3 && $result['postingMode'] === 'plan', 'Materialization did not apply the reviewed planned rows.');
    $rows = readTool($client, 'budgetcheck_list_transactions', $scope + [
        'from' => '2028-01-31', 'to' => '2028-03-31', 'categoryId' => $category,
    ])['transactions'];
    check(count($rows) === 3 && array_unique(array_column($rows, 'isPlanned')) === [true], 'Materialization duplicated or booked forecast rows.');
    $original = $rows[0];
    $promotion = $scope + ['transactionId' => $original['id'], 'version' => $original['version']];
    $booked = writeTool($client, 'budgetcheck_promote_planned_transaction', $promotion, true);
    check($booked['transactionId'] === $original['id'] && $booked['version'] === $original['version'] + 1,
        'Promotion changed the native transaction identity or did not advance its revision.');
    check($booked['booked'] === true && $booked['paymentEvidence'] === false && $booked['paymentStatus'] === 'not_established',
        'Promoting a plan was treated as payment.');
    $afterPromotion = readTool($client, 'budgetcheck_list_transactions', $scope + [
        'from' => '2028-01-31', 'to' => '2028-03-31', 'categoryId' => $category,
    ])['transactions'];
    check(count($afterPromotion) === 3 && count(array_filter($afterPromotion, static fn (array $row): bool => $row['isPlanned'])) === 2,
        'Promotion changed or duplicated an unrelated occurrence.');
    $paused = writeTool($client, 'budgetcheck_update_recurring_income', $rule + ['isActive' => false])['rule'];
    check($paused['id'] === $created['id'] && $paused['isActive'] === false && $paused['direction'] === 'income', 'Pause did not update the existing income rule.');
    check(readTool($client, 'budgetcheck_preview_recurring_occurrences', $rule + ['through' => '2028-05-31'])['occurrences'] === [],
        'A paused recurrence projected new movements.');
    writeTool($client, 'budgetcheck_update_recurring_income', $rule + ['isActive' => true, 'amountMinor' => 37500]);
    $next = readTool($client, 'budgetcheck_preview_recurring_occurrences', $rule + ['through' => '2028-05-31'])['occurrences'];
    check(array_column($next, 'date') === ['2028-04-30', '2028-05-31']
        && array_column(array_column($next, 'amount'), 'minor') === [37500, 37500],
        'Reactivation with a new amount did not preserve the month-end anchor and future-only amount.');
    $scheduled = writeTool($client, 'budgetcheck_schedule_recurring_amount_revision', $rule + [
        'effectiveDate' => '2028-05-01', 'amountMinor' => 41250,
    ], true)['revision'];
    $future = readTool($client, 'budgetcheck_preview_recurring_occurrences', $rule + ['through' => '2028-05-31'])['occurrences'];
    check(array_column(array_column($future, 'amount'), 'minor') === [37500, 41250],
        'An effective-dated amendment applied outside its reviewed period.');
    check(readTool($client, 'budgetcheck_read_recurring_amount_revisions', $rule)['items'][0]['id'] === $scheduled['id'],
        'Effective-dated amendment did not retain its native identity.');
    $previous = readTool($client, 'budgetcheck_read_transaction', $scope + ['transactionId' => $original['id']])['transaction'];
    check($previous['amount']['minor'] === 35000, 'Editing an income rule changed the booked occurrence amount.');
    $recorded = readTool($client, 'budgetcheck_read_recurring_occurrence_history', $rule);
    $counts = array_count_values(array_column($recorded['items'], 'outcome'));
    check(($counts['generated'] ?? 0) === 3 && ($counts['promoted'] ?? 0) === 1,
        'Occurrence history did not preserve generation and exact promotion.');
    $promotions = array_values(array_filter($recorded['items'], static fn (array $row): bool => $row['outcome'] === 'promoted'));
    check($promotions[0]['transactionId'] === $original['id'] && $promotions[0]['amountMinor'] === 35000
        && $promotions[0]['currencyCode'] === 'EUR', 'Promotion history did not preserve the exact transaction and amount.');
    $first = readTool($client, 'budgetcheck_read_recurring_occurrence_history', $rule + ['limit' => 1]);
    $next = readTool($client, 'budgetcheck_read_recurring_occurrence_history', $rule + ['afterId' => $first['nextAfterId']]);
    check(!in_array($first['items'][0]['id'], array_column($next['items'], 'id'), true), 'Recurring history repeated a page item.');

    Server::get(\OCA\BudgetCheck\Service\SnapshotService::class)->close($workspaceId, 'audit-admin', '2028-04');
    $omittedRemainder = writeTool($client, 'budgetcheck_materialize_recurring_occurrences', $rule + ['through' => '2028-05-31'], true)['materialization'];
    check($omittedRemainder['omittedClosedCount'] === 1 && $omittedRemainder['appliedCount'] === 1,
        'Native generation did not skip the closed April occurrence.');
    $omissions = readTool($client, 'budgetcheck_read_recurring_occurrence_history', $rule + ['from' => '2028-04-01', 'to' => '2028-04-30']);
    check(count($omissions['items']) === 1 && $omissions['items'][0]['occurrenceDate'] === '2028-04-30'
        && $omissions['items'][0]['outcome'] === 'skipped_closed' && $omissions['items'][0]['transactionId'] === null,
        'The occurrence history did not identify the exact skipped closed date.');
    $may = readTool($client, 'budgetcheck_read_recurring_occurrence_history', $rule + ['from' => '2028-05-31', 'to' => '2028-05-31']);
    check($may['items'][0]['amountMinor'] === 41250, 'Native materialization did not use the effective amount.');
    return ['id' => $created['id'], 'workspace' => $workspaceId, 'promotedId' => $original['id'], 'verifyAmountRevision' => true];
}

function verifyExpenseSplits(McpClient $client, string $uid): array {
    $party = 'fixture-party';
    $expenseWorkspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Private expenses rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'privacyMode' => 'private',
    ])['workspace']['id'];
    $debtWorkspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Private opening balance rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'privacyMode' => 'private',
    ])['workspace']['id'];
    foreach ([$expenseWorkspace, $debtWorkspace] as $workspace) {
        writeTool($client, 'budgetcheck_add_workspace_member', ['workspaceId' => $workspace, 'userId' => $party, 'role' => 'viewer']);
    }
    $opening = writeTool($client, 'budgetcheck_record_internal_debt', [
        'workspaceId' => $debtWorkspace, 'title' => 'Reviewed opening debt', 'debtorId' => $party, 'creditorId' => $uid,
        'amountMinor' => 170558, 'incurredOn' => '2028-12-01',
    ])['debt']['id'];
    $debtScope = ['workspaceId' => $debtWorkspace, 'debtId' => $opening];
    writeTool($client, 'budgetcheck_mark_opening_debt', $debtScope + ['reason' => 'Confirmed synthetic opening balance'], true);
    $expenses = ['workspaceId' => $expenseWorkspace];
    $category = writeTool($client, 'budgetcheck_create_category', $expenses + [
        'name' => 'Shared rehearsal expenses', 'type' => 'expense',
    ])['category']['id'];
    $rentDate = '2028-12-01';
    $rent = writeTool($client, 'budgetcheck_create_recurring_expense', $expenses + [
        'categoryId' => $category, 'title' => 'Pending December rent', 'amountMinor' => 30000,
        'frequency' => 'monthly', 'startDate' => $rentDate, 'postingMode' => 'plan',
    ])['rule']['id'];
    writeTool($client, 'budgetcheck_materialize_recurring_occurrences', $expenses + [
        'ruleId' => $rent, 'through' => $rentDate,
    ], true);
    $rentRange = $expenses + ['categoryId' => $category, 'from' => $rentDate, 'to' => $rentDate];
    $forecastRent = readTool($client, 'budgetcheck_list_transactions', $rentRange)['transactions'];
    $asOf = ['workspaceId' => $debtWorkspace, 'participantId' => $party, 'counterpartyId' => $uid];
    $pendingBalance = readTool($client, 'budgetcheck_read_partner_balance', $asOf + ['throughDate' => $rentDate]);
    check(count($forecastRent) === 1 && $forecastRent[0]['isPlanned'] === true && $forecastRent[0]['amount']['minor'] === 30000
        && readTool($client, 'budgetcheck_list_transactions', $rentRange + ['isPlanned' => false])['total'] === 0
        && readTool($client, 'budgetcheck_list_internal_debts', $expenses)['debts'] === []
        && $pendingBalance['totalsByCurrency'][0]['payableMinor'] === 170558,
        'A 300 EUR forecast rent produced a booked transaction or changed the opening debt.');
    $create = static fn (string $title, string $date, int $amount): int => writeTool($client, 'budgetcheck_create_transaction', [
        'workspaceId' => $expenseWorkspace, 'categoryId' => $category, 'bookingDate' => $date,
        'direction' => 'expense', 'amountMinor' => $amount, 'title' => $title,
    ])['transactionId'];
    $historyId = $create('Opening balance evidence expense', '2028-11-30', 6701);
    $original = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('split-source-receipt.txt', 'Synthetic receipt');
    $history = ['workspaceId' => $expenseWorkspace, 'transactionId' => $historyId];
    $receipt = writeTool($client, 'budgetcheck_attach_transaction_receipt', $history + ['fileId' => $original->getId()])['receipt'];
    Server::get(\OCA\BudgetCheck\Service\SnapshotService::class)->close($expenseWorkspace, $uid, '2028-11');
    $historicalSplit = writeTool($client, 'budgetcheck_classify_expense_split', $history + [
        'version' => 1, 'payerId' => $uid, 'scope' => 'common', 'method' => 'basis_points',
        'allocations' => [
            ['beneficiaryId' => $uid, 'kind' => 'common', 'basisPoints' => 5000],
            ['beneficiaryId' => $party, 'kind' => 'common', 'basisPoints' => 5000, 'debtWorkspaceId' => $debtWorkspace, 'includedInExistingDebtId' => $opening],
        ],
    ], true);
    $byParty = array_column($historicalSplit['allocations'], null, 'beneficiaryId');
    check(array_sum(array_column($historicalSplit['allocations'], 'amountMinor')) === 6701
        && $byParty[$party]['debtId'] === $opening && $byParty[$party]['debtDisposition'] === 'included_opening_balance',
        'Closed history classification did not preserve the exact shares and opening debt reference.');
    check($historicalSplit['bookedHasPaymentEvidence'] === false, 'A split falsely asserted payment.');
    $originalDebt = readTool($client, 'budgetcheck_read_internal_debt', $debtScope)['debt'];
    check($originalDebt['id'] === $opening && $originalDebt['amountMinor'] === 170558, 'Opening debt principal changed after documenting history.');
    check(readTool($client, 'budgetcheck_list_internal_debts', ['workspaceId' => $expenseWorkspace])['debts'] === [],
        'Documenting an included expense created a second obligation.');
    $linkedReceipts = readTool($client, 'budgetcheck_list_transaction_receipts', $history)['receipts'];
    check($linkedReceipts[0]['id'] === $receipt['id'], 'Split moved or replaced the original file reference.');

    $new = $create('Current split expense', '2028-12-02', 10000);
    $newScope = ['workspaceId' => $expenseWorkspace, 'transactionId' => $new];
    $bookedSplit = writeTool($client, 'budgetcheck_classify_expense_split', $newScope + [
        'version' => 1, 'payerId' => $uid, 'scope' => 'common', 'method' => 'amounts',
        'allocations' => [
            ['beneficiaryId' => $uid, 'kind' => 'common', 'amountMinor' => 5000],
            ['beneficiaryId' => $party, 'kind' => 'common', 'amountMinor' => 5000],
        ],
    ], true);
    $debts = readTool($client, 'budgetcheck_list_internal_debts', ['workspaceId' => $expenseWorkspace])['debts'];
    check(count($debts) === 1 && $debts[0]['amountMinor'] === 5000, 'Confirmed new expense did not create exactly one payable partner share.');
    $booked = readTool($client, 'budgetcheck_list_transactions', [
        'workspaceId' => $expenseWorkspace, 'from' => '2028-12-02', 'to' => '2028-12-02',
    ]);
    check($booked['total'] === 1 && $booked['transactions'][0]['id'] === $new, 'Partner classification duplicated the booked expense.');
    $destructive = readTool($client, 'budgetcheck_delete_transaction', $newScope + ['version' => 1]);
    check(!$client->tool('budgetcheck_delete_transaction', $newScope + [
        'version' => 1, 'confirm' => true, 'plan_state' => $destructive['plan_state'], 'operation_id' => $destructive['operation_id'],
    ])->ok(), 'A write deleted an expense with a confirmed split.');

    writeTool($client, 'budgetcheck_record_internal_settlement', $debtScope + [
        'amountMinor' => 15000, 'paidOn' => '2028-12-02', 'settlementType' => 'expense_compensation', 'concept' => 'Synthetic compensation',
    ], true);
    $earlier = readTool($client, 'budgetcheck_read_partner_balance', $asOf + ['throughDate' => $rentDate]);
    $later = readTool($client, 'budgetcheck_read_partner_balance', $asOf + ['throughDate' => '2028-12-02']);
    check($earlier['totalsByCurrency'][0]['payableMinor'] === 170558
        && $later['totalsByCurrency'][0]['payableMinor'] === 155558
        && $later['debts'][0]['origin'] === 'opening_balance',
        'Cutoff balance did not distinguish the original amount, documented opening balance and later compensation.');
    fwrite(STDERR, "BudgetCheck forecast rent left the 1,705.58 EUR opening amount unchanged and the distinct 150 EUR compensation applied once.\n");

    $uiId = $create('Browser personal expense', '2028-12-03', 1234);
    return ['id' => $historyId, 'workspace' => $expenseWorkspace, 'debtWorkspace' => $debtWorkspace,
        'openingDebtId' => $opening, 'newSplitId' => $bookedSplit['splitId'], 'uiTransactionId' => $uiId, 'actorUid' => $uid];
}

function verifyTreasury(McpClient $client, string $uid): array {
    $date = (new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    $workspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Treasury rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
        'privacyMode' => 'private',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspace];
    $party = 'fixture-party';
    writeTool($client, 'budgetcheck_add_workspace_member', $scope + ['userId' => $party, 'role' => 'viewer']);
    check(readTool($client, 'mcp_status')['check']['budgetcheck']['budgetcheck_create_treasury_account']['state'] === 'available',
        'The registered treasury tools are not listed as available.');
    $opening = static fn (string $name, string $accountScope, int $balance, string $currency = 'EUR'): array =>
        writeTool($client, 'budgetcheck_create_treasury_account', $scope + [
            'name' => $name, 'scope' => $accountScope, 'openingBalanceMinor' => $balance, 'currencyCode' => $currency,
            'openingEffectiveDate' => $date, 'accountIdentity' => 'rehearsal-' . strtolower(str_replace(' ', '-', $name)),
        ], true)['account'];
    $bank = $opening('Common bank', 'common', 100000);
    $cash = $opening('Common cash', 'common', 10000);
    $personal = $opening('Personal advance account', 'personal', 30000);
    $otherCurrency = $opening('USD cash account', 'common', 10000, 'USD');
    $balance = static fn (int $id): int => readTool($client, 'budgetcheck_read_treasury_account', $scope + ['accountId' => $id])['account']['calculatedBalanceMinor'];
    check($bank['openingBalanceSource'] === 'declared' && $bank['calculationAsOfDate'] === $date
        && $bank['reconciliation']['reconciledBalanceMinor'] === null, 'Opening, calculated and reconciliation states were confused.');
    $events = static fn (array $input): array => writeTool($client, 'budgetcheck_record_treasury_event', $scope + ['eventDate' => $date] + $input, true)['event'];
    $personalInput = $scope + [
        'eventIdentity' => 'personal-advance', 'eventDate' => $date, 'eventKind' => 'personal_advance',
        'amountMinor' => 10000, 'fromAccountId' => $personal['id'], 'concept' => 'Supplies paid personally',
    ];
    $preview = readTool($client, 'budgetcheck_record_treasury_event', $personalInput);
    check($preview['treasury']['commonCashEffectMinor'] === 0, 'A personally paid advance affected common cash.');
    writeTool($client, 'budgetcheck_record_treasury_event', $personalInput, true);
    check($balance($bank['id']) === 100000 && $balance($personal['id']) === 20000, 'The advance changed the wrong account.');
    $events(['eventIdentity' => 'contribution', 'eventKind' => 'partner_contribution', 'partnerUid' => $party,
        'amountMinor' => 20000, 'toAccountId' => $bank['id'], 'concept' => 'Cash contribution']);
    $events(['eventIdentity' => 'cash-transfer', 'eventKind' => 'internal_transfer', 'amountMinor' => 5000,
        'fromAccountId' => $bank['id'], 'toAccountId' => $cash['id'], 'concept' => 'Move between own accounts']);
    check($balance($bank['id']) === 115000 && $balance($cash['id']) === 15000, 'The common contribution and transfer have incorrect effects.');
    check(!$client->tool('budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => 'cross-currency', 'eventDate' => $date, 'eventKind' => 'internal_transfer',
        'fromAccountId' => $bank['id'], 'toAccountId' => $otherCurrency['id'], 'amountMinor' => 100,
    ])->ok(), 'A transfer between two different currencies was accepted.');
    $stale = $scope + ['eventIdentity' => 'stale-rehearsal-event', 'eventKind' => 'receipt', 'eventDate' => $date,
        'amountMinor' => 100, 'toAccountId' => $bank['id']];
    $stalePlan = readTool($client, 'budgetcheck_record_treasury_event', $stale);

    $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Rehearsal supplies', 'type' => 'expense'])['category']['id'];
    $transaction = writeTool($client, 'budgetcheck_create_transaction', $scope + [
        'categoryId' => $category, 'bookingDate' => $date, 'direction' => 'expense', 'amountMinor' => 10000, 'title' => 'Supplies to repay',
    ])['transactionId'];
    $split = writeTool($client, 'budgetcheck_classify_expense_split', $scope + [
        'transactionId' => $transaction, 'version' => 1, 'payerId' => $party, 'scope' => 'common', 'method' => 'amounts',
        'allocations' => [
            ['beneficiaryId' => $uid, 'kind' => 'common', 'amountMinor' => 5000],
            ['beneficiaryId' => $party, 'kind' => 'common', 'amountMinor' => 5000],
        ],
    ]);
    $debt = array_column($split['allocations'], 'debtId', 'beneficiaryId')[$uid];
    $settlement = writeTool($client, 'budgetcheck_record_internal_settlement', $scope + [
        'debtId' => $debt, 'amountMinor' => 5000, 'paidOn' => $date, 'settlementType' => 'payment',
        'concept' => 'Rehearsal reimbursement already paid',
    ])['settlement']['id'];
    $reimbursement = ['eventIdentity' => 'rehearsal-reimbursement', 'eventKind' => 'partner_reimbursement',
        'fromAccountId' => $bank['id'], 'amountMinor' => 5000, 'partnerUid' => $party,
        'linkedDebtId' => $debt, 'linkedSettlementId' => $settlement, 'concept' => 'Paid earlier'];
    $repaid = $events($reimbursement);
    check($repaid['linkedSettlementId'] === $settlement && $repaid['linkedDebtId'] === $debt && $balance($bank['id']) === 110000,
        'Recorded reimbursement did not preserve the same settlement and cash movement identities.');
    check(!$client->tool('budgetcheck_record_treasury_event', $scope + ['eventDate' => $date, 'eventIdentity' => 'duplicate-reimbursement'] + $reimbursement)->ok(),
        'A second cash event was created for the same settlement.');
    $rejected = $client->tool('budgetcheck_record_treasury_event', $stale + [
        'confirm' => true, 'plan_state' => $stalePlan['plan_state'], 'operation_id' => $stalePlan['operation_id'],
    ]);
    check($balance($bank['id']) === 110000 && (!$rejected->ok() || ($rejected->structured()['requiresConfirmation'] ?? false)),
        'A stale plan overwrote the newly observed treasury balance.');
    $ledger = readTool($client, 'budgetcheck_list_transactions', $scope + ['from' => $date, 'to' => $date]);
    check(array_column($ledger['transactions'], 'id') === [$transaction], 'A cash event produced duplicate commercial expenses or income.');
    $listed = readTool($client, 'budgetcheck_list_treasury_events', $scope + ['accountId' => $bank['id'], 'limit' => 1]);
    check(count($listed['items']) === 1 && $listed['nextAfterId'] === $listed['items'][0]['id'], 'Cash event pagination lost the continuation cursor.');
    return ['id' => $bank['id'], 'workspace' => $workspace, 'date' => $date, 'reimbursementId' => $repaid['id'], 'settlementId' => $settlement];
}

function verifyStatements(McpClient $client, string $uid): array {
    $date = (new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    $workspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Statement rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspace];
    $makeAccount = static fn (string $name): int => writeTool($client, 'budgetcheck_create_treasury_account', $scope + [
        'name' => $name, 'scope' => 'common', 'openingBalanceMinor' => 10000,
        'openingEffectiveDate' => $date, 'currencyCode' => 'EUR',
    ])['account']['id'];
    $account = $makeAccount('Statement bank');
    $accountScope = $scope + ['accountId' => $account];
    $income = writeTool($client, 'budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => 'statement-cash-in', 'eventKind' => 'receipt', 'eventDate' => $date,
        'toAccountId' => $account, 'amountMinor' => 1000, 'concept' => 'Cash receipt confirmed separately',
    ])['event']['id'];
    $expense = writeTool($client, 'budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => 'statement-cash-out', 'eventKind' => 'payment', 'eventDate' => $date,
        'fromAccountId' => $account, 'amountMinor' => 500, 'concept' => 'Payment confirmed separately',
    ])['event']['id'];
    $file = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('bank-rehearsal.csv',
        "date;change;details;ref\n$date;10,00;Bank deposit;bank-in\n$date;-5,00;Bank debit;bank-out\n");
    $arguments = $accountScope + [
        'fileId' => $file->getId(),
        'mapping' => ['dateColumn' => 'date', 'amountColumn' => 'change', 'descriptionColumn' => 'details',
            'referenceColumn' => 'ref', 'dateFormat' => 'Y-m-d', 'delimiter' => ';', 'decimalSeparator' => ','],
        'closingBalance' => ['date' => $date, 'amount' => '105,00'],
    ];
    $preview = readTool($client, 'budgetcheck_import_treasury_statement', $arguments)['statement'];
    check($preview['totalRows'] === 2 && $preview['validRows'] === 2 && $preview['closingBalanceMinor'] === 10500,
        'The import preview did not preserve the mapped exact signed amounts and closing balance.');
    check(readTool($client, 'budgetcheck_list_treasury_statements', $accountScope)['items'] === [],
        'Import preview persisted a statement.');
    $result = writeTool($client, 'budgetcheck_import_treasury_statement', $arguments, true);
    $importId = $result['importId'];
    check(writeTool($client, 'budgetcheck_import_treasury_statement', $arguments)['importId'] === $importId,
        'Importing identical reviewed bytes created a second import.');
    $reconciliation = static fn (): array => readTool($client, 'budgetcheck_read_treasury_account', $accountScope)['account']['reconciliation'];
    check($reconciliation()['status'] === 'partial' && $reconciliation()['reconciledBalanceMinor'] === null,
        'Equal totals were claimed as reconciled before movement matching.');
    $target = $scope + ['importId' => $importId];
    $page = $target + ['limit' => 1];
    $first = readTool($client, 'budgetcheck_read_statement_reconciliation', $page);
    check($first['totals']['pending'] === 2 && $first['rows'][0]['candidateEventIds'] === [$income] && $first['nextAfterId'] !== null,
        'The first page did not preserve candidates, pending count and the native cursor.');
    writeTool($client, 'budgetcheck_confirm_statement_reconciliation', $page + [
        'selections' => [['rowId' => $first['rows'][0]['id'], 'eventId' => $income]],
    ], true);
    check($reconciliation()['status'] === 'partial' && $reconciliation()['pendingStatementRows'] === 1,
        'One match incorrectly completed or discarded the other row.');
    $second = readTool($client, 'budgetcheck_read_statement_reconciliation', $page + ['afterId' => $first['nextAfterId']]);
    check($second['rows'][0]['candidateEventIds'] === [$expense] && $second['nextAfterId'] === null,
        'The following page did not expose the remaining payment.');
    writeTool($client, 'budgetcheck_confirm_statement_reconciliation', $page + ['afterId' => $first['nextAfterId'],
        'selections' => [['rowId' => $second['rows'][0]['id'], 'eventId' => $expense]],
    ], true);
    $verified = $reconciliation();
    check($verified['status'] === 'reconciled' && $verified['reconciledBalanceMinor'] === 10500 && $verified['differenceMinor'] === 0,
        'All signed matches did not produce the proven exact closing balance.');
    check(array_column(readTool($client, 'budgetcheck_list_treasury_events', $accountScope)['items'], 'id') === [$income, $expense],
        'Statement import or reconciliation created a duplicate cash event.');
    $overlap = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('bank-rehearsal-overlap.csv',
        "date;change;details;ref\n$date;10,00;Bank deposit;bank-in\n");
    $overlapArgs = ['fileId' => $overlap->getId()] + $arguments;
    $secondImport = writeTool($client, 'budgetcheck_import_treasury_statement', $overlapArgs)['importId'];
    $overlapScope = $scope + ['importId' => $secondImport];
    $overlapRow = readTool($client, 'budgetcheck_read_statement_reconciliation', $overlapScope)['rows'][0];
    check($overlapRow['matchKind'] === 'known_source_reference' && $overlapRow['candidateEventIds'] === [$income],
        'A previously matched source reference failed to identify its existing cash event.');
    writeTool($client, 'budgetcheck_confirm_statement_reconciliation', $overlapScope + [
        'selections' => [['rowId' => $overlapRow['id'], 'eventId' => $income]],
    ]);
    check($reconciliation()['status'] === 'partial' && $reconciliation()['unmatchedCashEvents'] === 1
        && $reconciliation()['reconciledBalanceMinor'] === null,
        'A matching closing balance hid an omitted cash event that was matched only in another import.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'files', 'read', false);
    check(!$client->tool('budgetcheck_import_treasury_statement', $arguments)->ok(), 'CSV source was read after Files access was revoked.');
    $policy->setGrant($uid, 'files', 'read', true);
    $browserAccount = $makeAccount('Browser statement bank');
    $browserEvent = writeTool($client, 'budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => 'statement-browser-credit', 'eventKind' => 'receipt', 'eventDate' => $date,
        'toAccountId' => $browserAccount, 'amountMinor' => 223, 'concept' => 'Browser bank credit',
    ])['event']['id'];
    return ['id' => $browserAccount, 'workspace' => $workspace, 'date' => $date, 'browserEventId' => $browserEvent];
}

function verifyEconomicDocuments(McpClient $client, string $uid): array {
    $date = (new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
    $workspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Document rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspace];
    $party = 'fixture-party';
    writeTool($client, 'budgetcheck_add_workspace_member', $scope + ['userId' => $party, 'role' => 'viewer']);
    $counterparty = writeTool($client, 'budgetcheck_create_counterparty', $scope + ['name' => 'Synthetic service supplier'], true)['payee'];
    $collector = writeTool($client, 'budgetcheck_create_counterparty', $scope + ['name' => 'Synthetic collection agency'])['payee'];
    check(readTool($client, 'budgetcheck_search_counterparties', $scope + ['query' => 'service supplier'])['items'][0]['id'] === $counterparty['id'],
        'A created native counterparty was not recovered by search.');
    $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Shared services', 'type' => 'expense'])['category']['id'];
    $transaction = writeTool($client, 'budgetcheck_create_transaction', $scope + [
        'categoryId' => $category, 'bookingDate' => $date, 'direction' => 'expense', 'amountMinor' => 9600, 'title' => 'Qualified shared amount',
    ])['transactionId'];
    $split = writeTool($client, 'budgetcheck_classify_expense_split', $scope + [
        'transactionId' => $transaction, 'version' => 1, 'payerId' => $uid, 'scope' => 'common', 'method' => 'amounts',
        'allocations' => [
            ['beneficiaryId' => $uid, 'kind' => 'common', 'amountMinor' => 4800],
            ['beneficiaryId' => $party, 'kind' => 'common', 'amountMinor' => 4800],
        ],
    ]);
    $share = array_column($split['allocations'], null, 'beneficiaryId')[$uid];
    $original = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('source-document.pdf', "%PDF-1.4\n%%EOF\n");
    $input = $scope + [
        'direction' => 'expense', 'counterpartyPayeeId' => $counterparty['id'], 'collectorPayeeId' => $collector['id'],
        'payerId' => $uid, 'requestKey' => 'native-document-source', 'reference' => 'SYN-2026-03', 'issueDate' => $date,
        'sourceFileId' => $original->getId(),
        'lines' => [
            ['description' => 'Shared service line', 'baseMinor' => 8000, 'taxMinor' => 1600],
            ['description' => 'Personal line excluded from shared expense', 'baseMinor' => 4000, 'taxMinor' => 800],
        ],
    ];
    $document = writeTool($client, 'budgetcheck_create_economic_document', $input, true)['document'];
    $target = $scope + ['documentId' => $document['id']];
    check($document['totalMinor'] === 14400 && $document['counterpartyName'] === $counterparty['name']
        && $document['collectorName'] === $collector['name'] && $document['dueDate'] === null, 'Document creation lost monetary or counterparty facts.');
    $link = writeTool($client, 'budgetcheck_link_economic_document_expense', $target + [
        'lineId' => $document['lines'][0]['id'], 'expenseWorkspaceId' => $workspace, 'transactionId' => $transaction,
        'splitId' => $split['splitId'], 'splitAllocationId' => $share['id'], 'amountMinor' => 4800, 'requestKey' => 'document-line-share',
    ], true);
    $partial = writeTool($client, 'budgetcheck_record_economic_document_payment', $target + [
        'amountMinor' => 2000, 'requestKey' => 'document-payment-date-unknown',
    ], true);
    check($partial['document']['payments'][0]['paidOn'] === null && $partial['document']['outstandingMinor'] === 12400,
        'Recording a partial payment inferred a date or changed the outstanding amount incorrectly.');
    $account = writeTool($client, 'budgetcheck_create_treasury_account', $scope + [
        'name' => 'Document bank', 'scope' => 'common', 'openingBalanceMinor' => 10000,
        'openingEffectiveDate' => $date, 'currencyCode' => 'EUR',
    ])['account']['id'];
    $event = writeTool($client, 'budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => 'document-treasury-payment', 'eventKind' => 'payment', 'fromAccountId' => $account,
        'amountMinor' => 3000, 'eventDate' => $date,
    ])['event']['id'];
    $linkedPayment = writeTool($client, 'budgetcheck_record_economic_document_payment', $target + [
        'amountMinor' => 3000, 'treasuryEventId' => $event, 'requestKey' => 'document-payment-matched',
    ], true);
    check($linkedPayment['document']['outstandingMinor'] === 9400 && $linkedPayment['document']['payments'][1]['treasuryEventId'] === $event
        && $linkedPayment['document']['payments'][1]['paidOn'] === $date, 'Known cash event link did not preserve the payment ID/date and final outstanding amount.');
    $read = readTool($client, 'budgetcheck_read_economic_document', $target + ['includeSourceFile' => true])['document'];
    check($read['sourceFile']['fileId'] === $original->getId() && count($read['expenseReferences']) === 1
        && $read['expenseReferences'][0]['id'] === $link['allocationId'] && $read['expenseReferences'][0]['amountMinor'] === 4800,
        'The source file or explicit partial allocation was lost, or a full invoice was allocated.');
    $dup = ['requestKey' => 'reviewed-possible-duplicate'] + $input;
    $duplicatePlan = readTool($client, 'budgetcheck_create_economic_document', $dup);
    check($duplicatePlan['preview']['possibleDuplicates'][0]['id'] === $document['id'], 'Possible duplicate was not shown in review.');
    check(!$client->tool('budgetcheck_create_economic_document', $dup + ['confirm' => true,
        'plan_state' => $duplicatePlan['plan_state'], 'operation_id' => $duplicatePlan['operation_id'],
    ])->ok(), 'A known possible duplicate was created without explicit review.');
    check(array_column(readTool($client, 'budgetcheck_list_transactions', $scope + ['from' => $date, 'to' => $date])['transactions'], 'id') === [$transaction],
        'Recording the mixed document or its payments duplicated the ledger movement.');
    return ['id' => $document['id'], 'workspace' => $workspace, 'date' => $date, 'paymentId' => $linkedPayment['paymentId'],
        'fileId' => $original->getId(), 'accountId' => $account, 'eventId' => $event, 'transactionId' => $transaction,
        'allocationId' => $link['allocationId'], 'splitId' => $split['splitId'], 'counterpartyId' => $counterparty['id'],
        'unallocatedShareId' => array_column($split['allocations'], null, 'beneficiaryId')[$party]['id']];
}

function verifyWorkspaceIntegrity(McpClient $client, string $uid): void {
    $fixture = verifyEconomicDocuments($client, $uid);
    $scope = ['workspaceId' => $fixture['workspace']];
    $target = $scope + ['documentId' => $fixture['id'], 'accountId' => $fixture['accountId']];
    $files = Server::get(IRootFolder::class)->getUserFolder($uid);
    $original = $files->getById($fixture['fileId'])[0];
    $etag = $original->getEtag();
    $tool = 'budgetcheck_read_workspace_integrity';
    $initial = readTool($client, $tool, $target + ['expectedOriginalEtag' => $etag])['sections'];
    check($initial['original']['status'] === 'matches_supplied_etag' && $initial['original']['fileId'] === $fixture['fileId']
        && $initial['nativeCapabilities']['economicDocuments'] === 'available' && $initial['treasury']['accountId'] === $fixture['accountId'],
        'Integrity did not resolve the exact original, capability and treasury account.');
    $original->putContent("%PDF-1.4\n% Revised synthetic original\n%%EOF\n");
    $updated = readTool($client, $tool, $target + ['expectedOriginalEtag' => $etag])['sections'];
    check($updated['original']['status'] === 'differs_from_supplied_etag', 'Integrity missed a modified original.');
    $duplicate = writeTool($client, 'budgetcheck_create_economic_document', $scope + [
        'direction' => 'expense', 'counterpartyPayeeId' => $fixture['counterpartyId'], 'reference' => 'SYN-2026-03',
        'requestKey' => 'integrity-duplicate', 'duplicateDocumentId' => $fixture['id'], 'duplicateReason' => 'Synthetic duplicate review',
        'lines' => [['description' => 'Synthetic review', 'baseMinor' => 100, 'taxMinor' => 0]],
    ])['document']['id'];
    $page = readTool($client, $tool, $scope + ['limit' => 1])['sections']['economicDocuments'];
    $reviews = readTool($client, $tool, $scope)['sections']['economicDocuments'];
    check($page['nextAfterId'] === $fixture['id'] && $page['candidateGroups'] === []
        && $reviews['candidateGroups'] === [[$fixture['id'], $duplicate]]
        && $reviews['recordedReviews'][0]['documentId'] === $duplicate,
        'The integrity view lost page coverage or treated a candidate as a globally established duplicate.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'files', 'read', false);
    try {
        $restricted = readTool($client, $tool, $target)['sections'];
        check($restricted['original'] === ['status' => 'unavailable'], 'Integrity exposed an original after Files access was removed.');
    } finally {
        $policy->setGrant($uid, 'files', 'read', true);
    }
    echo "Workspace integrity resolved a modified original, scoped account diagnostics and bounded duplicate candidates.\n";
}

function verifyStatementChain(McpClient $client, string $uid, bool $browserSeed = false): array {
    $today = new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid'));
    $opening = $today->modify('-4 days')->format('Y-m-d');
    $priorDate = $today->modify('-2 days')->format('Y-m-d');
    $currentDate = $today->modify('-1 day')->format('Y-m-d');
    $workspaceId = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Consecutive bank statements', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspaceId];
    $accountId = writeTool($client, 'budgetcheck_create_treasury_account', $scope + [
        'name' => 'Consecutive coverage bank', 'scope' => 'common', 'openingBalanceMinor' => 10000,
        'openingEffectiveDate' => $opening, 'currencyCode' => 'EUR',
    ])['account']['id'];
    $account = $scope + ['accountId' => $accountId];
    $addIncome = static fn (string $identity, string $date, int $amount): int => writeTool($client, 'budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => $identity, 'eventKind' => 'receipt', 'eventDate' => $date,
        'toAccountId' => $accountId, 'amountMinor' => $amount, 'concept' => $identity,
    ])['event']['id'];
    $folder = Server::get(IRootFolder::class)->getUserFolder($uid);
    $makeImport = static function (string $name, string $date, string $value, string $closing) use ($client, $account, $folder): int {
        $file = $folder->newFile($name . '.csv', "date;change;details;ref\n$date;$value;Bank deposit;$name\n");
        return writeTool($client, 'budgetcheck_import_treasury_statement', $account + [
            'fileId' => $file->getId(), 'mapping' => ['dateColumn' => 'date', 'amountColumn' => 'change',
                'descriptionColumn' => 'details', 'referenceColumn' => 'ref', 'dateFormat' => 'Y-m-d',
                'decimalSeparator' => ',', 'delimiter' => ';'],
            'closingBalance' => ['date' => $date, 'amount' => $closing],
        ])['importId'];
    };
    $read = static fn (int $id): array => readTool($client, 'budgetcheck_read_statement_reconciliation', $scope + ['importId' => $id]);
    $match = static function (int $importId, int $eventId) use ($client, $read, $scope): int {
        $row = $read($importId)['rows'][0];
        check($row['candidateEventIds'] === [$eventId], 'The selected statement row lost its exact candidate.');
        writeTool($client, 'budgetcheck_confirm_statement_reconciliation', $scope + ['importId' => $importId,
            'selections' => [['rowId' => $row['id'], 'eventId' => $eventId]],
        ]);
        return $row['id'];
    };
    $reconciliation = static fn (): array => readTool($client, 'budgetcheck_read_treasury_account', $account)['account']['reconciliation'];
    $first = $addIncome('chain-first-credit', $priorDate, 1000);
    $prior = $makeImport('chain-first-statement', $priorDate, '10,00', '110,00');
    $priorRow = $match($prior, $first);
    check($reconciliation()['status'] === 'reconciled', 'The predecessor did not certify the opening-to-close coverage.');
    $second = $addIncome('chain-second-credit', $currentDate, 500);
    $current = $makeImport('chain-second-statement', $currentDate, '5,00', '115,00');
    $currentRow = $match($current, $second);
    check($reconciliation()['status'] === 'partial' && $reconciliation()['reconciledBalanceMinor'] === null,
        'An isolated later statement claimed coverage over an earlier event.');
    $tool = 'budgetcheck_link_consecutive_statements';
    $target = $scope + ['priorImportId' => $prior, 'currentImportId' => $current];
    $review = readTool($client, $tool, $target);
    check($review['prior']['importId'] === $prior && $review['prior']['closingBalanceMinor'] === 11000
        && $review['current']['importId'] === $current && $review['current']['closingBalanceMinor'] === 11500,
        'The preview did not expose both exact statement IDs and balances.');
    if ($browserSeed) {
        return ['workspace' => $workspaceId, 'id' => $accountId, 'priorImportId' => $prior,
            'currentImportId' => $current, 'priorClosingDate' => $priorDate, 'currentClosingDate' => $currentDate];
    }
    $link = writeTool($client, $tool, $target, true);
    $confirmed = $reconciliation();
    check($link['chainId'] > 0 && $link['priorImportId'] === $prior && $link['currentImportId'] === $current
        && $confirmed['status'] === 'reconciled' && $confirmed['coverageFrom'] === $priorDate
        && $confirmed['coverageFromExclusive'] === true && $confirmed['closingDate'] === $currentDate
        && $confirmed['reconciledBalanceMinor'] === 11500,
        'The confirmed interval did not certify the exact next statement.');
    $reverse = $client->tool($tool, $scope + ['priorImportId' => $current, 'currentImportId' => $prior]);
    check(!$reverse->ok(), 'A reversed statement interval was accepted.');
    check($read($prior)['rows'][0]['id'] === $priorRow && $read($prior)['rows'][0]['reconciledEventId'] === $first
        && $read($current)['rows'][0]['id'] === $currentRow && $read($current)['rows'][0]['reconciledEventId'] === $second,
        'Linking changed an original statement row or matching identity.');
    $addIncome('chain-backdated-unmatched', $priorDate, 123);
    $stale = $reconciliation();
    check($stale['status'] === 'partial' && $stale['reconciledBalanceMinor'] === null,
        'A previously certified link ignored an unmatched event inserted into its predecessor period.');
    echo "BudgetCheck consecutive statements recovered original IDs and exact date coverage, then withdrew certification after a backdated difference.\n";
    return $link;
}

function verifyAtomicDocumentIntake(McpClient $client, string $uid): void {
    $fixture = verifyEconomicDocuments($client, $uid);
    $scope = ['workspaceId' => $fixture['workspace']];
    $account = $scope + ['accountId' => $fixture['accountId']];
    $cash = readTool($client, 'budgetcheck_read_treasury_account', $account)['account']['calculatedBalanceMinor'];
    $folder = Server::get(IRootFolder::class)->getUserFolder($uid);
    $file = $folder->newFile('intake-rehearsal-original.pdf', '%PDF-1.4 synthetic input');
    $tool = 'budgetcheck_intake_economic_document_with_expense_split';
    $args = $scope + [
        'direction' => 'expense', 'counterpartyPayeeId' => $fixture['counterpartyId'], 'payerId' => $uid,
        'requestKey' => 'native-atomic-source', 'reference' => 'SYN-ATOMIC-1300', 'issueDate' => $fixture['date'],
        'sourceFileId' => $file->getId(), 'expectedSourceFileEtag' => $file->getEtag(),
        'lines' => [['description' => 'Synthetic partial allocation', 'baseMinor' => 1100, 'taxMinor' => 200]],
        'linePosition' => 1, 'expenseWorkspaceId' => $fixture['workspace'], 'transactionId' => $fixture['transactionId'],
        'splitId' => $fixture['splitId'], 'splitAllocationId' => $fixture['unallocatedShareId'],
        'amountMinor' => 1101, 'allocationRequestKey' => 'native-atomic-reference',
    ];
    check(!$client->tool($tool, ['linePosition' => 2] + $args)->ok(), 'An unspecified submitted line received a plan.');
    $old = readTool($client, $tool, $args);
    check($old['preview']['remainingLineMinor'] === 1300 && $old['preview']['remainingShareMinor'] === 4800,
        'Intake preview lost the exact line and share capacities.');
    $file->putContent('%PDF-1.4 reviewed synthetic input');
    $stale = $client->tool($tool, $args + [
        'confirm' => true, 'plan_state' => $old['plan_state'], 'operation_id' => $old['operation_id'],
    ]);
    $before = readTool($client, 'budgetcheck_list_economic_documents', $scope)['items'];
    check(($stale->structured()['operation']['state'] ?? null) !== 'succeeded' && array_column($before, 'id') === [$fixture['id']],
        'A stale original left a new economic document.');
    $created = writeTool($client, $tool, ['expectedSourceFileEtag' => $file->getEtag()] + $args, true);
    $native = readTool($client, 'budgetcheck_read_economic_document',
        $scope + ['documentId' => $created['document']['id'], 'includeSourceFile' => true])['document'];
    $allocation = $native['expenseReferences'][0];
    check($native['sourceFile']['fileId'] === $file->getId() && $native['totalMinor'] === 1300
        && count($native['expenseReferences']) === 1 && $allocation['lineId'] === $native['lines'][0]['id']
        && $allocation['amountMinor'] === 1101 && $allocation['id'] === $created['allocationId']
        && $allocation['transactionId'] === $fixture['transactionId'],
        'Compound intake returned an incorrect native document, Files, or expense allocation identity.');
    check(readTool($client, 'budgetcheck_read_treasury_account', $account)['account']['calculatedBalanceMinor'] === $cash
        && array_column(readTool($client, 'budgetcheck_list_transactions', $scope + [
            'from' => $fixture['date'], 'to' => $fixture['date'],
        ])['transactions'], 'id') === [$fixture['transactionId']],
        'The document intake created another cash event or ledger booking.');
    echo "BudgetCheck atomic intake recovered exact Files, document, line and existing split IDs, rejected a stale source and left cash and ledger intact.\n";
}

function verifyBudgetPaymentVoid(McpClient $client, string $uid, bool $audit = false): void {
    $fixture = verifyEconomicDocuments($client, $uid);
    $workspaceScope = ['workspaceId' => $fixture['workspace']];
    $target = $workspaceScope + ['documentId' => $fixture['id']];
    $account = $workspaceScope + ['accountId' => $fixture['accountId']];
    $before = readTool($client, 'budgetcheck_read_treasury_account', $account)['account'];
    $args = $target + ['paymentId' => $fixture['paymentId'], 'reason' => 'Recorded against the wrong invoice'];
    $plan = readTool($client, 'budgetcheck_void_economic_document_payment', $args);
    check($plan['outstandingBeforeMinor'] === 9400 && $plan['outstandingAfterMinor'] === 12400
        && $plan['payment']['treasuryEventId'] === $fixture['eventId'], 'The payment correction preview used incorrect amounts or source.');
    $void = writeTool($client, 'budgetcheck_void_economic_document_payment', $args, true);
    check($void['paymentId'] === $args['paymentId'] && $void['document']['outstandingMinor'] === 12400,
        'The payment correction did not restore the outstanding amount against the same document.');
    $page = readTool($client, 'budgetcheck_read_economic_document',
        $target + ['paymentsAfterId' => $fixture['paymentId'] - 1, 'paymentsLimit' => 1])['paymentsPage'];
    $payment = $page['items'][0];
    check($payment['id'] === $fixture['paymentId'] && $payment['status'] === 'voided' && $payment['voidReason'] === $args['reason']
        && $payment['treasuryEventId'] === $fixture['eventId'] && $page['nextAfterId'] === null,
        'The native voided record or its source link was lost when paging.');
    check(!$client->tool('budgetcheck_void_economic_document_payment', $args)->ok(), 'A voided payment was proposed for a second correction.');
    $after = readTool($client, 'budgetcheck_read_treasury_account', $account)['account'];
    check($after['calculatedBalanceMinor'] === $before['calculatedBalanceMinor']
        && $after['id'] === $before['id'] && $after['reconciliation'] === $before['reconciliation']
        && array_column(readTool($client, 'budgetcheck_list_transactions', $workspaceScope + [
            'from' => $fixture['date'], 'to' => $fixture['date'],
        ])['transactions'], 'id') === [$fixture['transactionId']],
        'Documentary payment correction changed cash or the general ledger.');
    if ($audit) {
        $auditScope = $workspaceScope + ['kind' => 'economic_document', 'objectId' => $fixture['id'], 'limit' => 1];
        $first = readTool($client, 'budgetcheck_read_business_history', $auditScope);
        $second = readTool($client, 'budgetcheck_read_business_history', $auditScope + ['afterId' => $first['nextAfterId'] ?? 0]);
        $entry = $second['items'][0];
        check($first['items'][0]['status'] === 'recorded' && $entry['id'] === $fixture['paymentId']
            && $entry['createdBy'] === $uid && $entry['voidedBy'] === $uid && $entry['voidReason'] === $args['reason']
            && $entry['treasuryEventId'] === $fixture['eventId'] && $second['nextAfterId'] === null,
            'Business audit lost the actor, correction, treasury origin or original payment identity.');
    }
    if ($audit) {
        $party = 'fixture-party';
        $debt = writeTool($client, 'budgetcheck_record_internal_debt', $workspaceScope + [
            'title' => 'Synthetic audit settlement', 'debtorId' => $party, 'creditorId' => $uid,
            'amountMinor' => 1300, 'incurredOn' => $fixture['date'],
        ])['debt']['id'];
        $debtScope = $workspaceScope + ['debtId' => $debt];
        $paid = writeTool($client, 'budgetcheck_record_internal_settlement', $debtScope + [
            'amountMinor' => 1100, 'paidOn' => $fixture['date'], 'settlementType' => 'expense_compensation',
            'concept' => 'Synthetic advanced expense compensation',
        ]);
        $settlementId = $paid['settlement']['id'];
        $reason = 'Synthetic incorrect classification';
        writeTool($client, 'budgetcheck_reverse_internal_settlement',
            $debtScope + ['settlementId' => $settlementId, 'reason' => $reason], true);
        $history = readTool($client, 'budgetcheck_read_business_history',
            $workspaceScope + ['kind' => 'internal_debt', 'objectId' => $debt]);
        check($history['record']['createdBy'] === $uid && $history['items'][0]['id'] === $settlementId
            && $history['items'][0]['reversal']['reason'] === $reason
            && $history['items'][0]['reversal']['reversedBy'] === $uid,
            'Business audit lost the original settlement, actor or correction reason.');
    }
    echo "BudgetCheck void kept history, cash and ledger intact and restored the exact outstanding amount.\n";
}

function verifyAnnualPlans(McpClient $client, string $uid): array {
    $date = new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid'));
    $year = (int)$date->format('Y');
    $workspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Annual plan rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspace];
    $openingForecast = readTool($client, 'budgetcheck_read_forecast', $scope);
    check($openingForecast['projected']['expense'] === null && $openingForecast['projected']['income'] === null
        && $openingForecast['asOf']['timezone'] === 'Europe/Madrid' && $openingForecast['cash']['forecastEndingCashByCurrency'] === null,
        'An empty result forecast or cash forecast asserted a zero or guessed date.');
    $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Annual fees', 'type' => 'expense'])['category']['id'];
    $months = static fn (?int $annual): array => array_map(static fn (int $m): array => [
        'month' => $m, 'plannedMinor' => $annual === null ? null : ($m === 12 ? $annual : 0), 'reserveMinor' => 1300,
    ], range(1, 12));
    $created = writeTool($client, 'budgetcheck_create_annual_plan', $scope + [
        'title' => 'Annual license', 'calendarYear' => $year, 'categoryId' => $category, 'payerId' => $uid,
        'requestKey' => 'annual-license-create', 'revision' => ['knownAnnualPriceMinor' => null, 'months' => $months(null)],
    ], true);
    $plan = $created['plan'] ?? $created;
    check($plan['knownAnnualPriceMinor'] === null && $plan['planningAverage'] === null && $plan['months'][0]['reserveMinor'] === 1300,
        'The annual plan inferred a price or treated a reserve as an actual payment.');
    $target = $scope + ['planId' => $plan['id']];
    $revised = writeTool($client, 'budgetcheck_append_annual_plan_revision', $target + [
        'requestKey' => 'annual-license-agreed', 'revision' => ['knownAnnualPriceMinor' => 12001, 'months' => $months(12001)],
    ], true);
    $updated = $revised['plan'] ?? $revised;
    check($updated['id'] === $plan['id'] && $updated['revisionId'] !== $plan['revisionId']
        && $updated['planningAverage']['floorMinor'] === 1000 && $updated['planningAverage']['remainderMinor'] === 1
        && $updated['months'][11]['plannedMinor'] === 12001 && $updated['months'][11]['reserveMinor'] === 1300,
        'Annual revision lost the plan identity, exact monthly distribution, independent reserve or planning average remainder.');
    $old = readTool($client, 'budgetcheck_read_annual_plan', $target + ['revisionId' => $plan['revisionId']]);
    $old = $old['plan'] ?? $old;
    check($old['knownAnnualPriceMinor'] === null, 'A revised estimate overwrote the prior unknown annual price.');
    $transaction = writeTool($client, 'budgetcheck_create_transaction', $scope + [
        'categoryId' => $category, 'bookingDate' => $date->format('Y-m-d'), 'direction' => 'expense', 'amountMinor' => 4100,
        'title' => 'Booked annual fee share',
    ])['transactionId'];
    writeTool($client, 'budgetcheck_link_annual_plan_actual', $target + [
        'requestKey' => 'annual-license-booked', 'transactionId' => $transaction, 'payerId' => $uid,
    ], true);
    $linked = readTool($client, 'budgetcheck_read_annual_plan', $target);
    $linked = $linked['plan'] ?? $linked;
    check($linked['actuals'][0]['transactionId'] === $transaction && $linked['bookedActualMinor'] === 4100
        && $linked['cashPaidMinor'] === null && $linked['cashPaymentEvidenceAvailable'] === false,
        'A booked expense link lost its native transaction identity or was treated as cash evidence.');
    $forecast = readTool($client, 'budgetcheck_read_forecast', $scope);
    check($forecast['results']['bookedToDate']['expense']['minor'] === 4100
        && $forecast['projected']['income'] === null && $forecast['projected']['netResult'] === null,
        'The result forecast reported missing income as zero or discarded the booked expense.');
    Server::get(\OCA\BudgetCheck\Service\SnapshotService::class)->close($workspace, $uid, $date->format('Y-m'));
    $closed = readTool($client, 'budgetcheck_read_forecast', $scope);
    check($closed['results']['coverage']['monthClosed'] === true && $closed['dataSufficient'] === true
        && $closed['projected']['income']['minor'] === 0 && $closed['projected']['expense']['minor'] === 4100
        && $closed['projected']['netResult']['minor'] === -4100,
        'A closed month with no income must report known zero and a complete booked result.');
    Server::get(\OCA\BudgetCheck\Service\SnapshotService::class)->reopen($workspace, $uid, $date->format('Y-m'));
    $version = $linked['actuals'][0]['transactionVersionAtLink'];
    writeTool($client, 'budgetcheck_update_transaction', $scope + ['transactionId' => $transaction, 'version' => $version, 'amountMinor' => 4200]);
    $changed = readTool($client, 'budgetcheck_read_annual_plan', $target)['plan'];
    check($changed['bookedActualMinor'] === null && $changed['reviewedLinkedAmountMinor'] === 4100
        && $changed['bookedActualCoverage'] === 'linked_source_changed' && $changed['actuals'][0]['sourceChangedSinceLink'],
        'A changed transaction was presented as a verified annual booked actual, or its reviewed amount was lost.');

    return ['id' => $plan['id'], 'workspace' => $workspace, 'date' => $date->format('Y-m-d'), 'year' => $year, 'priorRevisionId' => $updated['revisionId']];
}

function verifyCustomerProposals(McpClient $client, string $uid): array {
    $workspaceId = readTool($client, 'customercheck_list_workspaces')['workspaces'][0]['id'];
    $workspace = ['workspaceId' => $workspaceId];
    $company = writeTool($client, 'customercheck_create_company', $workspace + ['name' => 'Proposal customer', 'country' => 'ES'])['company'];
    $scope = $workspace + ['companyId' => $company['id']];
    $create = 'customercheck_create_commercial_proposal';
    $append = 'customercheck_append_commercial_proposal_version';
    $read = 'customercheck_read_commercial_proposal';
    $listed = 'customercheck_list_commercial_proposals';
    $accept = 'customercheck_accept_commercial_proposal_version';
    $base = ['stableKey' => 'proposal-2028-fixture', 'pricingModel' => 'recurring', 'cadence' => 'monthly',
        'priceStatus' => 'pending', 'amountMinor' => null, 'scope' => 'Site support and updates'];
    $first = writeTool($client, $create, $scope + $base, true);
    check($first['current']['amountMinor'] === null && $first['current']['revision'] === 1,
        'The first proposal did not retain the unknown monthly price.');
    $target = $scope + ['proposalId' => $first['id']];
    check(!$client->tool($accept, $target + ['revision' => 1])->ok(), 'A pending price was accepted.');
    $priced = ['expectedRevision' => 1, 'priceStatus' => 'agreed', 'amountMinor' => 35000, 'setupAmountMinor' => 0,
        'currencyCode' => 'EUR', 'currencyDecimals' => 2, 'taxTreatment' => 'excluded',
        'startStatus' => 'provisional', 'startsOn' => '2028-07-01', 'validUntil' => '2028-08-03',
        'billingResponsibleUid' => $uid, 'lines' => [['label' => 'Printed materials', 'kind' => 'extra', 'optional' => true, 'amountMinor' => null]]];
    $current = writeTool($client, $append, $target + $priced + array_diff_key($base, ['stableKey' => true]), true);
    check($current['id'] === $first['id'] && $current['current']['revision'] === 2
        && $current['current']['amountMinor'] === 35000 && $current['current']['setupAmountMinor'] === 0
        && $current['current']['lines'][0]['amountMinor'] === null, 'A proposal successor lost the stable ID or exact price and optional line.');
    $acceptanceInput = $target + ['revision' => 2];
    $nativeEvidence = class_exists(\OCA\CustomerCheck\Service\CommercialProposalEvidenceService::class);
    if ($nativeEvidence) {
        $home = Server::get(IRootFolder::class)->getUserFolder($uid);
        $folder = $home->newFolder('Proposal fixture originals');
        $file = $folder->newFile('approved-proposal.pdf', 'Synthetic source document');
        $external = $home->newFile('unrelated-proposal.pdf', 'Outside the company folder');
        $documents = Server::get(\OCA\CustomerCheck\Service\CompanyDocumentsService::class);
        $documents->linkFromPicker($company['id'], $uid, $folder->getId(), null, $company['updatedAt']);
        $attach = 'customercheck_attach_commercial_proposal_evidence';
        $link = $acceptanceInput + ['fileId' => $file->getId(), 'expectedEtag' => $file->getEtag()];
        check(!$client->tool($attach, ['fileId' => $external->getId(), 'expectedEtag' => $external->getEtag()] + $link)->ok(),
            'The native proposal accepted a file outside its company folder.');
        $old = readTool($client, $attach, $link);
        $policy = Server::get(GrantPolicy::class);
        $policy->setGrant($uid, 'files', 'read', false);
        check(!$client->tool($attach, $link + [
            'confirm' => true, 'plan_state' => $old['plan_state'], 'operation_id' => $old['operation_id'],
        ])->ok(), 'A proposal attachment executed after the Files grant was removed.');
        $policy->setGrant($uid, 'files', 'read', true);
        $old = readTool($client, $attach, $link);
        $file->putContent('Reviewed synthetic approved document');
        $obsolete = $client->tool($attach, $link + [
            'confirm' => true, 'plan_state' => $old['plan_state'], 'operation_id' => $old['operation_id'],
        ]);
        check(($obsolete->structured()['operation']['state'] ?? null) !== 'succeeded', 'An obsolete file version was attached.');
        $evidence = writeTool($client, $attach, ['expectedEtag' => $file->getEtag()] + $link, true);
        $acceptanceInput['evidenceId'] = $evidence['id'];
        check(!$client->tool($accept, ['revision' => 1] + $acceptanceInput)->ok(), 'Evidence was selectable for a different version.');
    }
    $accepted = writeTool($client, $accept, $acceptanceInput, true);
    if ($nativeEvidence) {
        $readEvidence = 'customercheck_read_commercial_proposal_evidence';
        $scopeEvidence = $target + ['revision' => 2];
        $found = readTool($client, $readEvidence, $scopeEvidence);
        check(count($found['items']) === 1 && $found['acceptanceEvidence']['fileId'] === $file->getId()
            && $found['acceptanceEvidence']['id'] === $evidence['id'], 'The native acceptance lost the versioned source file identity.');
        $policy = Server::get(GrantPolicy::class);
        $policy->setGrant($uid, 'files', 'read', false);
        check(!$client->tool($readEvidence, $scopeEvidence)->ok(), 'Removing the MCP Files grant still allowed proposal evidence reads.');
        $policy->setGrant($uid, 'files', 'read', true);
        $outsideFolder = $home->newFolder('Proposal fixture outside scope');
        $scopeWriter = Server::get(\OCA\Mcp\Access\ResourceScope\ResourceScopeWriter::class);
        $state = Server::get(\OCA\Mcp\Db\PolicyStateMapper::class);
        $scopeWriter->setResourceScope($state->state()['revision'], $uid, $uid, 'files', [(string)$outsideFolder->getId()]);
        try {
            $restricted = readTool($client, $readEvidence, $scopeEvidence);
            check($restricted['items'] === [['available' => false]] && $restricted['acceptanceEvidence'] === ['available' => false],
                'The proposal disclosed a file outside the active MCP Files scope.');
            check(!$client->tool($attach, ['expectedEtag' => $file->getEtag()] + $link)->ok(),
                'The proposal offered to attach an original outside the active MCP Files scope.');
        } finally {
            $scopeWriter->setResourceScope($state->state()['revision'], $uid, $uid, 'files', null);
        }
        $file->putContent('A later edit to the source file');
        $hidden = readTool($client, $readEvidence, $scopeEvidence);
        check($hidden['items'] === [['available' => false]] && $hidden['acceptanceEvidence'] === ['available' => false],
            'The changed Files source leaked a stale evidence identity.');
    }
    check($accepted['accepted']['versionId'] === $current['current']['id'] && $accepted['accepted']['acceptedBy'] === $uid,
        'Exact proposal version acceptance lost the native version or actor.');
    check(!$client->tool($append, $target + $priced + array_diff_key($base, ['stableKey' => true]))->ok(),
        'An obsolete proposal revision was accepted as the base for a new version.');
    $next = writeTool($client, $append, $target + ['expectedRevision' => 2, 'priceStatus' => 'free', 'amountMinor' => 0]
        + $priced + array_diff_key($base, ['stableKey' => true]), true);
    $history = readTool($client, $read, $target + ['limit' => 1]);
    $older = readTool($client, $read, $target + ['limit' => 1, 'beforeRevision' => $history['nextBeforeRevision']]);
    check($next['current']['revision'] === 3 && $next['current']['acceptance'] === null
        && $next['current']['amountMinor'] === 0 && $history['versions'][0]['acceptance']['versionId'] === $current['current']['id']
        && $older['versions'][0]['amountMinor'] === null && $older['nextBeforeRevision'] === null,
        'Proposal paging or the new version changed the old amount, zero or exact acceptance.');
    $listing = readTool($client, $listed, $scope);
    check(array_column($listing['items'], 'id') === [$first['id']], 'The company dossier did not find the native proposal.');
    $other = writeTool($client, 'customercheck_create_company', $workspace + ['name' => 'Unrelated proposal customer', 'country' => 'ES'])['company'];
    check(!$client->tool($read, ['companyId' => $other['id']] + $target)->ok(), 'The proposal was readable from another company.');
    return ['id' => $company['id'], 'proposalId' => $first['id'], 'workspace' => $workspaceId, 'acceptedId' => $current['current']['id']];
}

function verifyCustomerTerms(McpClient $client, string $uid): array {
    $spaces = readTool($client, 'customercheck_list_workspaces')['workspaces'];
    check($spaces !== [], 'The synthetic user has no CustomerCheck workspace.');
    $scope = ['workspaceId' => (int)$spaces[0]['id']];
    $ids = [];
    foreach (['Fixture Origen' => 30000, 'Fixture Acces' => 35000] as $name => $amount) {
        $company = writeTool($client, 'customercheck_create_company', $scope + ['name' => $name, 'country' => 'ES'])['company']['id'];
        $target = $scope + ['companyId' => $company];
        $date = $amount === 35000 ? '2026-12-01' : null;
        $first = writeTool($client, 'customercheck_append_commercial_terms', $target + [
            'expectedRevision' => 0, 'priceStatus' => 'pending', 'billingCadence' => 'monthly', 'effectiveDateStatus' => 'unknown',
        ], true);
        $terms = $target + [
            'expectedRevision' => 1, 'priceStatus' => 'agreed', 'amountCents' => $amount, 'billingCadence' => 'monthly',
            'billingResponsibleUid' => $uid, 'effectiveDateStatus' => $date === null ? 'unknown' : 'provisional',
        ];
        if ($date !== null) { $terms['effectiveDate'] = $date; }
        $appended = writeTool($client, 'customercheck_append_commercial_terms', $terms, true);
        $read = readTool($client, 'customercheck_read_commercial_terms', $target + ['limit' => 1]);
        check($read['current']['amountCents'] === $amount && $read['current']['effectiveDate'] === $date
            && $read['current']['billingCadence'] === 'monthly' && $read['current']['billingResponsibleUid'] === $uid
            && $read['seriesId'] === $first['seriesId'] && $read['current']['id'] === $appended['current']['id']
            && $read['history']['hasMore'] && $read['history']['nextBeforeRevision'] === 2,
            'Customer commercial fee, date status, role, identity or bounded history did not round-trip.');
        $older = readTool($client, 'customercheck_read_commercial_terms', $target + ['beforeRevision' => 2, 'limit' => 1]);
        check($older['history']['items'][0]['amountCents'] === null && $older['history']['items'][0]['priceStatus'] === 'pending'
            && $older['current']['revision'] === 2 && !$older['history']['hasMore'], 'The native history did not preserve the pending price or current revision.');
        check(!$client->tool('customercheck_append_commercial_terms', ['expectedRevision' => 1] + $terms)->ok(),
            'A stale commercial mutation received a confirmable plan.');
        $ids[$name] = $company;
    }
    $target = $scope + ['companyId' => $ids['Fixture Origen']];
    $archive = writeTool($client, 'customercheck_set_company_archived', $target + ['archived' => true], true);
    check($archive['company']['archived'] === true && $archive['company']['id'] === $target['companyId'],
        'Archiving changed the company identity or missed the native state.');
    $read = readTool($client, 'customercheck_read_commercial_terms', $target);
    check($read['current']['amountCents'] === 30000, 'Archiving removed the commercial history.');
    $restore = writeTool($client, 'customercheck_set_company_archived', $target + ['archived' => false], true);
    check($restore['company']['archived'] === false && $restore['company']['id'] === $target['companyId'],
        'Restoring changed the company identity or missed the native state.');
    $priorAgreements = readTool($client, 'customercheck_list_agreements', $target)['items'];
    check($priorAgreements === [], 'Commercial terms created an unrelated Agreement record.');
    $agreement = writeTool($client, 'customercheck_create_agreement', $target + [
        'productCode' => 'custom', 'kind' => 'onetime', 'label' => 'Fixture one-time entitlement', 'startsAt' => '2026-12-01',
    ], true)['agreement']['id'];
    $agreementScope = $target + ['agreementId' => $agreement];
    $saved = writeTool($client, 'customercheck_update_agreement', $agreementScope + ['amountCents' => 1799], true);
    $nativeAgreement = readTool($client, 'customercheck_read_agreement', $agreementScope)['agreement'];
    check($saved['agreement']['id'] === $agreement && $nativeAgreement['id'] === $agreement
        && $nativeAgreement['priceKnowledge'] === 'recorded_amount' && $nativeAgreement['amountCents'] === 1799
        && $nativeAgreement['status'] === 'draft',
        'The agreement update lost its scope, state or native identity.');
    return ['id' => $ids['Fixture Acces'], 'workspace' => $scope['workspaceId']];
}

function verifyProjectDetails(McpClient $client): array {
    $customer = writeTool($client, 'projectcheck_create_customer', ['name' => 'Commercial fixture customer'])['customer']['id'];
    $created = writeTool($client, 'projectcheck_create_project', [
        'name' => 'Fixture commercial price', 'customerId' => $customer, 'totalBudget' => 2100, 'hourlyRate' => 125,
        'costRateMode' => 'project_member',
    ])['project'];
    $scope = ['projectId' => $created['id']];
    $initial = readTool($client, 'projectcheck_read_project', $scope);
    check($initial['project']['commercialPrice']['status'] === 'unknown'
        && $initial['project']['commercialPrice']['amount'] === null,
        'Legacy internal budget created an inferred commercial price.');
    $staleArgs = $scope + ['status' => 'estimated', 'priceType' => 'fixed', 'amount' => '900.10', 'currency' => 'EUR'];
    $stale = readTool($client, 'projectcheck_update_commercial_price', $staleArgs);
    $agreement = $scope + ['status' => 'agreed', 'priceType' => 'fixed', 'amount' => '920.00', 'currency' => 'EUR'];
    writeTool($client, 'projectcheck_update_commercial_price', $agreement, true);
    $obsolete = $client->tool('projectcheck_update_commercial_price', $staleArgs + [
        'confirm' => true, 'plan_state' => $stale['plan_state'], 'operation_id' => $stale['operation_id'],
    ]);
    check(!$obsolete->ok() || ($obsolete->structured()['operation']['state'] ?? null) !== 'succeeded',
        'An obsolete estimate overwrote the newly agreed commercial price.');
    $price = readTool($client, 'projectcheck_read_project', $scope);
    check($price['project']['commercialPrice'] === ['status' => 'agreed', 'type' => 'fixed', 'amount' => '920.00', 'currency' => 'EUR']
        && $price['budget']['total_budget'] === $initial['budget']['total_budget'],
        'Commercial price changed its precision, or altered the independent internal budget.');
    $effective = readTool($client, 'mcp_status');
    if (($effective['check']['projectcheck']['projectcheck_change_time_entry_billing_status']['state'] ?? null) === 'available') {
        writeTool($client, 'projectcheck_change_project_team_member', $scope + [
            'memberUserId' => $client->uid(), 'action' => 'add', 'role' => 'Manager', 'initialHourlyRate' => 28.5,
        ]);
        $entry = writeTool($client, 'projectcheck_create_own_time_entry', $scope + [
            'date' => date('Y-m-d'), 'hours' => 1.25, 'description' => 'Fixture billing marker entry',
        ], true)['timeEntry'];
        $billingArgs = ['timeEntryId' => $entry['id'], 'expectedBillingStatus' => 'open', 'targetBillingStatus' => 'invoiced'];
        $billed = writeTool($client, 'projectcheck_change_time_entry_billing_status', $billingArgs, true)['timeEntry'];
        $native = Server::get(\OCA\ProjectCheck\Db\TimeEntryMapper::class)->find($entry['id']);
        check($billed['id'] === $entry['id'] && $billed['billingStatus'] === 'invoiced'
            && $native->getBillingStatus() === 'invoiced' && (float)$native->getHours() === 1.25,
            'ProjectCheck billing marker changed the time identity or fabricated hours.');
        check(!$client->tool('projectcheck_change_time_entry_billing_status', $billingArgs)->ok(),
            'A stale billing status received a second confirmable operation.');
        fwrite(STDERR, "ProjectCheck single native billing transition and replay verified without cash or hours changes.\n");
    }
    $memberScope = $scope + ['memberUserId' => 'fixture-party'];
    $member = writeTool($client, 'projectcheck_change_project_team_member', $memberScope + [
        'action' => 'add', 'role' => 'Member', 'initialHourlyRate' => 20.25,
    ], true)['member'];
    $rate = writeTool($client, 'projectcheck_append_member_hourly_rate', $memberScope + [
        'hourlyRate' => 30.25, 'effectiveFrom' => '2026-07-01',
    ], true)['rate'];
    $history = readTool($client, 'projectcheck_read_member_hourly_rates', $memberScope)['rates'];
    check(in_array($rate['id'], array_column($history, 'id'), true) && $rate['hourlyRate'] === '30.25',
        'ProjectCheck native effective-dated member rate did not round-trip.');
    $changedMember = writeTool($client, 'projectcheck_change_project_team_member', $memberScope + [
        'action' => 'change_role', 'role' => 'Manager',
    ], true)['member'];
    $team = readTool($client, 'projectcheck_list_project_team', $scope)['items'];
    check($member['id'] === $changedMember['id'] && $changedMember['role'] === 'Manager'
        && in_array($member['id'], array_column($team, 'id'), true), 'ProjectCheck team role changed its membership identity.');
    $internal = writeTool($client, 'projectcheck_create_internal_project', ['name' => 'Fixture internal operations'], true)['project'];
    $internalScope = ['projectId' => $internal['id']];
    $same = writeTool($client, 'projectcheck_update_project', $internalScope + ['description' => 'Internal hours rehearsal'])['project'];
    check($same['projectType'] === 'internal' && $same['customer'] === null, 'An internal project received a synthetic customer.');
    $day = gmdate('Y-m-d');
    writeTool($client, 'projectcheck_create_own_time_entry', $internalScope + [
        'date' => $day, 'hours' => 1.25, 'description' => 'Internal rehearsal',
    ]);
    $entries = readTool($client, 'projectcheck_list_own_time_entries');
    check(in_array($internal['id'], array_column($entries['items'], 'projectId'), true),
        'The caller’s native time for a customerless project was dropped.');
    return ['id' => $created['id'], 'internalId' => $internal['id'], 'url' => $price['project']['url']];
}

function verifyContractEconomicLink(McpClient $client, string $uid): void {
    $fixture = verifyEconomicDocuments($client, $uid);
    $created = writeTool($client, 'contractcheck_create_contract_draft', [
        'title' => 'Contract invoice association fixture', 'type' => 'service', 'endDate' => '2028-08-31',
    ])['contract'];
    $folder = Server::get(IRootFolder::class)->getUserFolder($uid);
    $source = $folder->newFile('contract-economic-original.pdf', 'Synthetic contract evidence');
    $document = writeTool($client, 'contractcheck_link_document', [
        'contractId' => $created['id'], 'fileId' => $source->getId(), 'kind' => 'contract',
    ])['document'];
    $args = [
        'contractId' => $created['id'], 'contractDocumentId' => $document['id'],
        'budgetWorkspaceId' => $fixture['workspace'], 'budgetDocumentId' => $fixture['id'],
        'allocationId' => $fixture['allocationId'], 'requestKey' => 'contract-economic-link-fixture',
    ];
    $tool = 'contractcheck_link_budget_document';
    $read = 'contractcheck_read_budget_document_link';
    $confirmed = writeTool($client, $tool, $args, true);
    $link = $confirmed['link'];
    check($link['budgetDocumentId'] === $fixture['id'] && $link['allocationId'] === $fixture['allocationId']
        && $link['contractDocumentId'] === $document['id'] && $link['state'] === 'linked'
        && !array_key_exists('sourceFileId', $link), 'The native association changed the exact IDs or disclosed file metadata.');
    $scope = ['linkId' => $link['id']];
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'budgetcheck', 'read', false);
    check(!$client->tool($read, $scope)->ok(), 'A ContractCheck grant alone exposed a BudgetCheck relationship.');
    $policy->setGrant($uid, 'budgetcheck', 'read', true);
    $unlink = ['contractId' => $created['id'], 'documentId' => $document['id']];
    $plan = readTool($client, 'contractcheck_unlink_document', $unlink);
    $blocked = $client->tool('contractcheck_unlink_document', $unlink + [
        'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
    ]);
    check(($blocked->structured()['operation']['state'] ?? null) !== 'succeeded',
        'The source ContractCheck file was detached with an active economic link.');
    $detached = writeTool($client, 'contractcheck_detach_budget_document_link', $scope + [
        'reason' => 'Correct contract invoice association', 'requestKey' => 'contract-economic-detach-fixture',
    ], true)['link'];
    check($detached['id'] === $link['id'] && $detached['state'] === 'detached', 'The detached relationship lost its historic identity.');
    writeTool($client, 'contractcheck_unlink_document', $unlink, true);
    check($source->getContent() === 'Synthetic contract evidence' && readTool($client, $read, $scope)['link']['state'] === 'detached',
        'Removing the native document association lost the original file or authorized history.');
    echo "ContractCheck and BudgetCheck kept exact document and partial-allocation IDs, enforced both grants and preserved detached history.\n";
}

function verifyContractDraft(McpClient $client, string $uid): array {
    $draft = writeTool($client, 'contractcheck_create_contract_draft', [
        'title' => 'Fixture incomplete service', 'type' => 'service', 'termKind' => 'fixed',
    ], true)['contract'];
    $id = $draft['id'];
    check($draft['status'] === 'draft' && $draft['endDate'] === null && $draft['noticeAnchor'] === null && $draft['noticeUnit'] === null,
        'A ContractCheck draft invented a date or a notice field.');
    $activateArgs = ['id' => $id, 'revision' => $draft['revision']];
    $plan = readTool($client, 'contractcheck_activate_contract', $activateArgs);
    check(!$client->tool('contractcheck_activate_contract', $activateArgs + [
        'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
    ])->ok(), 'An incomplete draft was activated.');
    $current = readTool($client, 'contractcheck_read_contract', ['id' => $id])['contract'];
    check($current['status'] === 'draft' && $current['revision'] === $draft['revision'],
        'Rejected activation changed the native contract status or revision.');
    $indefinite = writeTool($client, 'contractcheck_create_contract_draft', [
        'title' => 'Fixture indefinite agreement', 'termKind' => 'indefinite', 'noticeAnchor' => 'anytime',
    ], true)['contract'];
    check($indefinite['endDate'] === null && $indefinite['termKind'] === 'indefinite', 'Indefinite draft lost its native term kind.');
    $original = Server::get(\OCP\Files\IRootFolder::class)->getUserFolder($uid)->newFile('contract-rehearsal.txt', 'Synthetic contract document');
    $document = writeTool($client, 'contractcheck_link_document', [
        'contractId' => $id, 'fileId' => $original->getId(), 'kind' => 'contract',
    ], true)['document'];
    $unlink = writeTool($client, 'contractcheck_unlink_document', ['contractId' => $id, 'documentId' => $document['id']], true);
    check($unlink['document']['id'] === $document['id'] && $unlink['linked'] === false
        && readTool($client, 'contractcheck_list_documents', ['contractId' => $id])['items'] === []
        && $original->getContent() === 'Synthetic contract document',
        'Unlinking the native contract document changed the original file or lost the link identity.');
    return ['id' => $id, 'revision' => $draft['revision']];
}

function verifyProjectWorkspaceLink(McpClient $client): array {
    $project = writeTool($client, 'projectcheck_create_internal_project', ['name' => 'Linked project fixture'])['project']['id'];
    $workspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Linked workspace fixture', 'type' => 'project', 'currencyCode' => 'EUR',
        'projectStartDate' => '2028-01-01', 'projectEndDate' => '2028-12-31',
    ])['workspace']['id'];
    $scope = ['projectId' => $project, 'workspaceId' => $workspace];
    $byProject = ['projectId' => $project];
    $byWorkspace = ['workspaceId' => $workspace];
    check(readTool($client, 'budgetcheck_read_project_workspace_link', $byProject)['link'] === null,
        'An implicit relationship existed before it was confirmed.');
    $args = $scope + ['requestKey' => 'initial-link'];
    $plan = readTool($client, 'budgetcheck_link_project_workspace', $args);
    $approval = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
    $linked = readTool($client, 'budgetcheck_link_project_workspace', $approval);
    $link = $linked['link'];
    check($linked['operation']['state'] === 'succeeded' && $link['state'] === 'active',
        'MCP could not confirm the project/workspace link.');
    foreach (['budgetcheck_read_project_workspace_link' => $byProject, 'budgetcheck_read_workspace_project_link' => $byWorkspace] as $tool => $target) {
        check(readTool($client, $tool, $target)['link']['id'] === $link['id'], 'Both link lookups must find the same ID.');
    }
    $month = $scope + ['yearMonth' => '2028-07', 'verifyStoredLink' => true, 'detailLimit' => 1];
    $category = writeTool($client, 'budgetcheck_create_category', $byWorkspace + ['name' => 'Linked project expense', 'type' => 'expense'])['category']['id'];
    $movement = writeTool($client, 'budgetcheck_create_transaction', $byWorkspace + [
        'categoryId' => $category, 'bookingDate' => '2028-07-14',
        'direction' => 'expense', 'amountMinor' => 920, 'title' => 'Related booked expense',
    ])['transactionId'];
    $report = readTool($client, 'budgetcheck_read_project_operations', $month)['linkedPeriod'];
    check($report['relationship']['id'] === $link['id'] && $report['bookedLedger']['items'][0]['id'] === $movement
        && $report['confirmedMargin'] === null && $report['currencyCode'] === 'EUR',
        'The linked period must retain source movements and keep unverified margin null.');
    $replayed = readTool($client, 'budgetcheck_link_project_workspace', $approval);
    check(($replayed['operation']['replayed'] ?? false) === true
        && $replayed['operation']['resource_refs'] === $linked['operation']['resource_refs'],
        'Confirming the same link twice changed its identity.');
    $other = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Other workspace fixture', 'type' => 'project', 'currencyCode' => 'EUR',
        'projectStartDate' => '2028-01-01', 'projectEndDate' => '2028-12-31',
    ])['workspace']['id'];
    check(!$client->tool('budgetcheck_link_project_workspace', [
        'projectId' => $project, 'workspaceId' => $other, 'requestKey' => 'occupied-project',
    ])->ok(), 'A conflicting active workspace association was accepted.');
    return ['id' => $link['id'], 'workspace' => $workspace, 'project' => $project,
        'otherWorkspace' => $other, 'originalApproval' => $approval];
}

function verifyProjectProfitability(McpClient $client): void {
    $fixture = verifyProjectWorkspaceLink($client);
    $workspace = ['workspaceId' => $fixture['workspace']];
    $reportArgs = $workspace + [
        'projectId' => $fixture['project'], 'yearMonth' => '2028-07', 'verifyStoredLink' => true, 'detailLimit' => 1,
    ];
    $reportTool = 'budgetcheck_read_project_operations';
    $category = writeTool($client, 'budgetcheck_create_category',
        $workspace + ['name' => 'Linked project revenue', 'type' => 'income'])['category']['id'];
    writeTool($client, 'budgetcheck_create_transaction', $workspace + [
        'categoryId' => $category, 'bookingDate' => '2028-07-14',
        'direction' => 'income', 'amountMinor' => 2000, 'title' => 'Booked revenue',
    ]);
    $party = writeTool($client, 'budgetcheck_create_counterparty',
        $workspace + ['name' => 'Synthetic collector'])['payee']['id'];
    $doc = writeTool($client, 'budgetcheck_create_economic_document', $workspace + [
        'direction' => 'income', 'counterpartyPayeeId' => $party, 'collectorPayeeId' => $party,
        'issueDate' => '2028-07-12', 'requestKey' => 'profitability-invoice', 'reference' => 'REHEARSAL-INVOICE',
        'lines' => [['description' => 'Synthetic invoice', 'baseMinor' => 3500, 'taxMinor' => 500]],
    ])['document'];
    writeTool($client, 'budgetcheck_record_economic_document_payment', $workspace + [
        'documentId' => $doc['id'], 'amountMinor' => 1100,
        'requestKey' => 'profitability-payment',
    ]);
    $report = readTool($client, $reportTool, $reportArgs + [
        'includeDocumentEvidence' => true, 'paymentDocumentId' => $doc['id'],
    ])['linkedPeriod'];
    $booked = $report['bookedWorkspaceResult'];
    check($booked['status'] === 'booked_workspace_result' && $booked['income']['minor'] === 2000
        && $booked['expense']['minor'] === 920 && $booked['netResult']['minor'] === 1080
        && $booked['bookedCount'] === 2 && count($report['bookedLedger']['items']) === 1
        && $report['bookedLedger']['nextOffset'] === 1 && $report['confirmedMargin'] === null,
        'The booked result depended on the detail page or was presented as a verified margin.');
    $documents = $report['documentEvidence'];
    $payments = $documents['documentaryPayments'];
    check($documents['items'][0]['id'] === $doc['id'] && $documents['items'][0]['totalMinor'] === 4000
        && $payments['collectorName'] === 'Synthetic collector' && $payments['items'][0]['amountMinor'] === 1100
        && $payments['items'][0]['treasuryEventId'] === null && $payments['items'][0]['paymentDateCoverage'] === 'unknown',
        'The period mixed gross invoicing, documentary payment and booked income.');
    $empty = readTool($client, $reportTool, ['yearMonth' => '2028-06'] + $reportArgs)['linkedPeriod'];
    check($empty['bookedWorkspaceResult']['status'] === 'no_booked_activity'
        && $empty['bookedWorkspaceResult']['netResult'] === null, 'A period with no activity was reported as break-even.');
    echo "Linked project reconciled a paged booked result and preserved separate invoice and payment evidence with margin unconfirmed.\n";
}

function verifyReviewedProjectMargin(McpClient $client): void {
    $period = new DateTimeImmutable('first day of previous month', new DateTimeZone('UTC'));
    $day = $period->format('Y-m-d');
    $calendar = ['yearMonth' => $period->format('Y-m')];
    $project = ['projectId' => writeTool($client, 'projectcheck_create_internal_project', [
        'name' => 'Reviewed margin fixture',
    ])['project']['id']];
    $workspace = ['workspaceId' => writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Reviewed margin workspace', 'type' => 'project', 'currencyCode' => 'EUR',
        'projectStartDate' => $day, 'projectEndDate' => $period->modify('last day of this month')->format('Y-m-d'),
    ])['workspace']['id']];
    writeTool($client, 'budgetcheck_link_project_workspace', $project + $workspace + ['requestKey' => 'fixture-margin']);
    $post = static function (string $direction, string $title, int $amount) use ($client, $workspace, $day): int {
        $category = writeTool($client, 'budgetcheck_create_category',
            $workspace + ['name' => $title, 'type' => $direction])['category']['id'];
        return writeTool($client, 'budgetcheck_create_transaction', $workspace + [
            'categoryId' => $category, 'bookingDate' => $day, 'direction' => $direction,
            'amountMinor' => $amount, 'title' => $title,
        ])['transactionId'];
    };
    $revenue = $post('income', 'Project revenue', 12000);
    $labor = $post('expense', 'Historical internal labor', 3100);
    $post('expense', 'Other project costs', 500);
    $entry = static fn (string $label): int => writeTool($client, 'projectcheck_create_own_time_entry', $project + [
        'date' => $day, 'hours' => 1.25, 'description' => $label,
    ])['timeEntry']['id'];
    $hours = [$entry('First assigned cost'), $entry('Second assigned cost')];
    $scope = $project + $workspace + $calendar;
    $report = static fn (): array => readTool($client, 'budgetcheck_read_project_operations',
        $scope + ['verifyStoredLink' => true, 'detailLimit' => 1])['linkedPeriod'];
    check($report()['confirmedMargin'] === null, 'The report confirmed a margin before evidence review.');
    $tool = 'budgetcheck_review_project_margin';
    $request = $scope + ['statement' => 'Reviewed all income, direct expenses and payroll entries for this completed project period.'];
    $incomplete = $request + ['laborAssignments' => [['expenseId' => $labor, 'timeEntryIds' => [$hours[0]]]]];
    check(!$client->tool($tool, $incomplete)->ok(), 'A margin was offered with one uncovered time entry.');
    $args = $request + ['laborAssignments' => [['expenseId' => $labor, 'timeEntryIds' => $hours]]];
    $saved = writeTool($client, $tool, $args, true)['review'];
    $confirmed = $report();
    check($saved['id'] > 0 && $saved['version'] === 1 && $saved['assessment']['internalLaborMinor'] === 3100
        && $saved['assessment']['revenueTransactionIds'] === [$revenue]
        && $confirmed['marginReview']['id'] === $saved['id']
        && $confirmed['confirmedMargin'] === ['minor' => 8400, 'currency' => 'EUR']
        && $confirmed['bookedWorkspaceResult']['confirmedMargin'] === $confirmed['confirmedMargin']
        && $confirmed['bookedWorkspaceResult']['missingMarginEvidence'] === [],
        'The confirmed project margin lost native identities or counted labor twice.');
    $row = readTool($client, 'budgetcheck_read_transaction', $workspace + ['transactionId' => $labor])['transaction'];
    writeTool($client, 'budgetcheck_update_transaction', $workspace + [
        'transactionId' => $labor, 'version' => $row['version'], 'amountMinor' => 3600,
    ]);
    $changed = $report();
    check($changed['confirmedMargin'] === null && $changed['marginReview']['status'] === 'review_outdated'
        && $changed['bookedWorkspaceResult']['confirmedMargin'] === null
        && $changed['bookedWorkspaceResult']['missingMarginEvidence'] !== [],
        'A changed booked cost did not invalidate the old margin evidence.');
    $second = writeTool($client, $tool, $args)['review'];
    check($second['version'] === 2 && $second['id'] !== $saved['id'] && $report()['confirmedMargin']['minor'] === 7900,
        'An updated native review overwrote its history or retained the previous result.');
    echo "Reviewed margin reconciled exact booked expenses and team time, preserved replays, and invalidated stale coverage.\n";
}

function verifyInventoryCycleCount(McpClient $client): array {
    $location = writeTool($client, 'inventorycheck_create_location', [
        'code' => 'CYCLE-FIXTURE', 'name' => 'Rehearsal stock shelf', 'kind' => 'warehouse',
    ])['id'];
    $item = writeTool($client, 'inventorycheck_create_item', [
        'sku' => 'CYCLE-ITEM', 'name' => 'Rehearsal untracked cable', 'uom' => 'each',
    ])['id'];
    $tracked = writeTool($client, 'inventorycheck_create_item', [
        'sku' => 'CYCLE-SERIAL', 'name' => 'Rehearsal tracked unit', 'uom' => 'each', 'trackMode' => 'serial',
    ])['id'];
    writeTool($client, 'inventorycheck_post_stock_movement', [
        'itemId' => $item, 'locationId' => $location, 'direction' => 'receive', 'quantity' => 7,
    ]);
    $created = writeTool($client, 'inventorycheck_create_cycle_count', [
        'locationId' => $location, 'name' => 'Rehearsal stocktake',
    ], true)['campaign'];
    $args = ['campaignId' => $created['id']];
    $started = writeTool($client, 'inventorycheck_start_cycle_count', $args, true)['campaign'];
    $campaign = readTool($client, 'inventorycheck_read_cycle_count', $args);
    $byItem = array_column($campaign['lines'], null, 'itemId');
    check($started['status'] === 'counting' && isset($byItem[$item]) && !isset($byItem[$tracked]),
        'Stocktake must include the untracked fixture but exclude the tracked fixture.');
    $list = readTool($client, 'inventorycheck_list_cycle_counts', ['status' => 'counting']);
    check(array_column($list['data'], 'id') === [$created['id']], 'The native count is absent from the scoped list.');
    check(!$client->tool('inventorycheck_close_cycle_count', $args)->ok(), 'An incomplete campaign was closable.');
    $line = $byItem[$item];
    foreach ($byItem as $itemId => $other) {
        if ($itemId !== $item) {
            writeTool($client, 'inventorycheck_set_cycle_count', $args + ['lineId' => $other['id'], 'qtyCounted' => (float)$other['systemQty']]);
        }
    }
    $counted = writeTool($client, 'inventorycheck_set_cycle_count', $args + ['lineId' => $line['id'], 'qtyCounted' => 5], true);
    check((float)$counted['line']['qtyCounted'] === 5.0, 'MCP and the frozen cycle count quantity differ.');
    $plan = readTool($client, 'inventorycheck_close_cycle_count', $args);
    return ['id' => $created['id'], 'lineId' => $line['id'], 'location' => $location, 'stockItem' => $item,
        'staleApproval' => $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']]];
}

function seedInventoryAsset(McpClient $client): array {
    $location = writeTool($client, 'inventorycheck_create_location', [
        'code' => 'ASSET-FIXTURE', 'name' => 'Rehearsal asset shelf', 'kind' => 'warehouse',
    ])['id'];
    $owners = [
        ['ownerKind' => 'company', 'companyName' => 'Rehearsal company A', 'shareBps' => 6000],
        ['ownerKind' => 'company', 'companyName' => 'Rehearsal company B', 'shareBps' => 4000],
    ];
    $args = ['action' => 'create', 'name' => 'Rehearsal serialized asset', 'assetTag' => 'FIXTURE-ASSET-1',
        'custody' => ['kind' => 'unassigned', 'locationId' => $location]];
    check(!$client->tool('inventorycheck_manage_asset', $args + ['owners' => [$owners[0]]])->ok(),
        'Native asset ownership accepted an incomplete split.');
    $created = writeTool($client, 'inventorycheck_manage_asset', $args + ['owners' => $owners], true)['record'];
    check($created['locationId'] === $location && $created['acquiredOn'] === null && $created['warrantyUntil'] === null,
        'The asset has invented purchase or warranty dates.');
    $list = readTool($client, 'inventorycheck_list_assets', ['status' => 'active']);
    check(array_column($list['items'], 'id') === [$created['id']], 'Native ownership is absent from the scoped list.');
    $revisions = ['action' => 'updateDetails', 'assetKey' => $created['assetKey'],
        'expectedRevision' => $created['revision'], 'name' => 'Stale asset update'];
    $before = readTool($client, 'inventorycheck_manage_asset', $revisions);
    return ['id' => $created['id'], 'key' => $created['assetKey'], 'location' => $location,
        'staleApproval' => $revisions + ['confirm' => true, 'plan_state' => $before['plan_state'], 'operation_id' => $before['operation_id']]];
}

function verifyContractCostsAndParties(McpClient $client, string $uid, int $contractId): void {
    $party = writeTool($client, 'contractcheck_create_party', [
        'name' => 'Fixture counterparty', 'contactEmail' => 'ignored-fixture@example.invalid',
    ], true)['party'];
    $partyKey = ['partyId' => $party['id']];
    $patched = writeTool($client, 'contractcheck_update_party', $partyKey + [
        'name' => 'Updated fixture counterparty', 'contactName' => null, 'contactEmail' => null,
        'contactPhone' => null, 'contactUid' => null, 'address' => null, 'notes' => null,
    ], true)['party'];
    $lookup = readTool($client, 'contractcheck_list_parties', ['search' => 'Updated fixture counterparty']);
    check($patched['id'] === $party['id'] && $patched['contactEmail'] === null
        && array_column($lookup['items'], 'id') === [$party['id']]
        && readTool($client, 'contractcheck_read_party', $partyKey)['party']['name'] === 'Updated fixture counterparty',
        'The native party did not retain its ID or clear the optional contact.');
    $scope = ['contractId' => $contractId];
    $cost = writeTool($client, 'contractcheck_add_cost', $scope + [
        'label' => 'Qualified monthly cost', 'amountCents' => 1235, 'currency' => 'EUR', 'interval' => 'monthly',
    ], true)['cost'];
    $oneOff = writeTool($client, 'contractcheck_add_cost', $scope + [
        'label' => 'Qualified one time cost', 'amountCents' => 900, 'currency' => 'GBP', 'interval' => 'once',
    ])['cost'];
    $page = readTool($client, 'contractcheck_read_costs', $scope + ['limit' => 1]);
    $next = readTool($client, 'contractcheck_read_costs', $scope + ['limit' => 1, 'afterId' => $page['nextAfterId']]);
    check($page['items'][0]['id'] === $cost['id'] && $page['items'][0]['validFrom'] === null
        && $next['items'][0]['id'] === $oneOff['id'] && $next['items'][0]['currency'] === 'GBP'
        && $next['nextAfterId'] === null, 'Contract cost pages changed identity, validity or currency.');
    $new = $scope + ['costId' => $cost['id'], 'label' => 'Updated exact figure', 'amountCents' => 1300,
        'currency' => 'EUR', 'interval' => 'monthly', 'validFrom' => '2028-06-01', 'validTo' => null];
    $review = readTool($client, 'contractcheck_update_cost', $new);
    $native = Server::get(\OCA\ContractCheck\Service\CostService::class);
    $native->update($contractId, $cost['id'], ['amountCents' => 1255] + $new, $uid);
    $old = $client->tool('contractcheck_update_cost', $new + [
        'confirm' => true, 'plan_state' => $review['plan_state'], 'operation_id' => $review['operation_id'],
    ]);
    check(($old->structured()['operation']['state'] ?? null) !== 'succeeded'
        && $native->getForContract($contractId, $cost['id'])->getAmountCents() === 1255,
        'An obsolete MCP plan overwrote the native cost update.');
    $revised = writeTool($client, 'contractcheck_update_cost', $new, true)['cost'];
    check($revised['id'] === $cost['id'] && $revised['amountCents'] === 1300 && $revised['validFrom'] === '2028-06-01'
        && $revised['validTo'] === null, 'The scoped native cost update changed ID, exact cents or explicit unknown date.');
    echo "ContractCheck paged cost sources, exact amounts and distinct currency, scoped CAS update and party edits verified.\n";
}

function verifyBudgetMonthClose(McpClient $client): void {
    $workspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Monthly close fixture', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspace, 'yearMonth' => '2028-07'];
    $category = writeTool($client, 'budgetcheck_create_category', [
        'workspaceId' => $workspace, 'name' => 'Closing fixture category', 'type' => 'expense',
    ])['category']['id'];
    $args = $scope + ['action' => 'close'];
    $first = readTool($client, 'budgetcheck_manage_monthly_close', $args);
    $movement = writeTool($client, 'budgetcheck_create_transaction', [
        'workspaceId' => $workspace, 'categoryId' => $category, 'bookingDate' => '2028-07-14',
        'direction' => 'expense', 'amountMinor' => 1300, 'title' => 'Booked expense before closing',
    ])['transactionId'];
    $stale = $client->tool('budgetcheck_manage_monthly_close', $args + [
        'confirm' => true, 'plan_state' => $first['plan_state'], 'operation_id' => $first['operation_id'],
    ]);
    check(($stale->structured()['operation']['state'] ?? null) !== 'succeeded', 'Monthly close accepted obsolete figures.');
    $line = ['workspaceId' => $workspace, 'transactionId' => $movement, 'version' => 1, 'amountMinor' => 1400];
    $plannedEdit = readTool($client, 'budgetcheck_update_transaction', $line);
    $closed = writeTool($client, 'budgetcheck_manage_monthly_close', $args, true);
    $id = $closed['snapshot']['snapshotId'];
    $status = readTool($client, 'mcp_status', ['check_operation_id' => $closed['operation']['operation_id']]);
    check($status['checkOperation']['state'] === 'applied' && $id > 0
        && !array_key_exists('resource_refs', $status['checkOperation']),
        'The read-only status could not verify the operation or exposed private references.');
    $unknown = readTool($client, 'mcp_status', ['check_operation_id' => str_repeat('0', 32) . '.1.' . str_repeat('0', 64)]);
    check($unknown['checkOperation'] === ['state' => 'unavailable'], 'An unknown operation produced private metadata.');
    check(!$client->tool('budgetcheck_update_transaction', $line)->ok(), 'A closed month offered a new edit plan.');
    $oldEdit = $client->tool('budgetcheck_update_transaction', $line + [
        'confirm' => true, 'plan_state' => $plannedEdit['plan_state'], 'operation_id' => $plannedEdit['operation_id'],
    ]);
    $before = readTool($client, 'budgetcheck_read_transaction', ['workspaceId' => $workspace, 'transactionId' => $movement])['transaction'];
    check(($oldEdit->structured()['operation']['state'] ?? null) !== 'succeeded' && $before['amount']['minor'] === 1300,
        'A closed month accepted an earlier edit plan or changed the ledger entry.');
    $reopened = writeTool($client, 'budgetcheck_manage_monthly_close', $scope + ['action' => 'reopen'], true)['snapshot'];
    check($reopened['snapshotId'] === $id && $reopened['reopened'] === true,
        'Reopening did not preserve the reviewed snapshot identity in its receipt.');
    writeTool($client, 'budgetcheck_update_transaction', $line);
    $after = readTool($client, 'budgetcheck_read_transaction', ['workspaceId' => $workspace, 'transactionId' => $movement])['transaction'];
    check($after['id'] === $movement && $after['amount']['minor'] === 1400, 'Reopening changed the native ledger ID or blocked the correction.');
    echo "BudgetCheck monthly close rejected stale totals, stored a native snapshot and operation status, blocked ledger edits, and reopened for correction.\n";
}

function verifyContractRenewalTask(McpClient $client, string $uid): void {
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'tasks', 'create', true);
    $policy->setGrant($uid, 'tasks', 'edit', true);
    $dav = Server::get(\OCA\DAV\CalDAV\CalDavBackend::class);
    $properties = ['{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set'
        => new \Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet(['VTODO'])];
    $principal = 'principals/users/' . $uid;
    $calendarId = (int)$dav->createCalendar($principal, 'renewal-rehearsal',
        ['{DAV:}displayname' => 'Renewal rehearsal'] + $properties);
    $dav->createCalendar($principal, 'other-renewal-rehearsal', ['{DAV:}displayname' => 'Another rehearsal calendar'] + $properties);

    $draft = writeTool($client, 'contractcheck_create_contract_draft', [
        'title' => 'Fixture renewable service', 'type' => 'service', 'endDate' => '2028-08-31',
        'termKind' => 'auto_renew', 'renewalValue' => 1, 'renewalUnit' => 'years',
        'noticeValue' => 30, 'noticeUnit' => 'days', 'noticeAnchor' => 'contract_end',
    ])['contract'];
    $contract = writeTool($client, 'contractcheck_activate_contract', ['id' => $draft['id'], 'revision' => $draft['revision']])['contract'];
    $calendar = '/remote.php/dav/calendars/' . $uid . '/renewal-rehearsal/';
    $tool = 'contractcheck_upsert_renewal_task';
    $args = ['contractId' => $contract['id'], 'revision' => $contract['revision'], 'calendar' => $calendar];
    $plan = readTool($client, $tool, $args);
    $approved = $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
    $initial = readTool($client, $tool, $approved);
    $same = readTool($client, $tool, $approved);
    check($initial['operation']['state'] === 'succeeded' && $initial['due'] === '2028-08-01'
        && $same['operation']['replayed'] && $same['reconciliation']['state'] === 'task_found',
        'Renewal task creation or response replay did not confirm the same native task.');
    $changed = writeTool($client, 'contractcheck_update_contract', [
        'id' => $contract['id'], 'revision' => $contract['revision'], 'endDate' => '2028-09-30',
    ])['contract'];
    $updated = writeTool($client, $tool, ['revision' => $changed['revision']] + $args);
    $item = $dav->getCalendarObject($calendarId, $updated['uid'] . '.ics');
    check($updated['uid'] === $initial['uid'] && $updated['due'] === '2028-08-31'
        && $updated['etag'] !== $initial['etag'] && count($dav->getCalendarObjects($calendarId)) === 1
        && is_array($item) && $item['uri'] === $updated['uid'] . '.ics',
        'The changed renewal did not update the exact underlying task in place.');
    check(!$client->tool($tool, ['revision' => $changed['revision'],
        'calendar' => '/remote.php/dav/calendars/' . $uid . '/other-renewal-rehearsal/'] + $args)->ok(),
        'A different calendar accepted the already bound reminder.');
    $policy->setGrant($uid, 'tasks', 'edit', false);
    check(!$client->tool($tool, $approved)->ok(), 'The lost response disclosed task data after Tasks edit access was removed.');
    echo "ContractCheck renewal kept one DAV task UID across deadlines, recovered the exact first response, and enforced calendar binding and current grant.\n";
}

function verifyProcurementReceiptLink(McpClient $client, string $uid, bool $browserSeed = false): array {
    $fixture = verifyEconomicDocuments($client, $uid);
    $document = ['workspaceId' => $fixture['workspace'], 'documentId' => $fixture['id']];
    $line = readTool($client, 'budgetcheck_read_economic_document', $document)['document']['lines'][0]['id'];
    $location = writeTool($client, 'inventorycheck_create_location', [
        'code' => 'PO-REHEARSAL', 'name' => 'Order rehearsal shelf', 'kind' => 'warehouse',
    ])['id'];
    $item = writeTool($client, 'inventorycheck_create_item', [
        'sku' => 'SYNTHETIC-ORDER-ITEM', 'name' => 'Synthetic purchased item', 'uom' => 'pcs',
    ])['id'];
    $receive = ['direction' => 'receive', 'itemId' => $item, 'locationId' => $location, 'quantity' => 2];
    $plain = writeTool($client, 'inventorycheck_post_stock_movement', $receive)['movementId'];
    $orders = Server::get(\OCA\InventoryCheck\Service\OrderSheetService::class);
    $quantity = Server::get(\OCA\Mcp\Modules\Check\InventoryCheck\Integration\InventoryCheckNativeRules::class)->toStorage(2);
    $draft = $orders->create($uid, null, 'Synthetic office supplier', null, [['itemId' => $item, 'qty' => $quantity]])['sheet'];
    $sheet = ['orderSheetId' => $draft['id']];
    check(readTool($client, 'inventorycheck_list_order_sheets', ['status' => 'draft'])['items'][0]['id'] === $draft['id'],
        'MCP did not list the exact existing native order sheet.');
    $orders->send($uid, $draft['id']);
    $negative = $sheet + ['direction' => 'issue'] + $receive;
    check(!$client->tool('inventorycheck_post_stock_movement', $negative)->ok(), 'A stock issue accepted a purchase receipt target.');
    $receipt = writeTool($client, 'inventorycheck_post_stock_movement', $receive + $sheet, true);
    check(!$client->tool('inventorycheck_post_stock_movement', $receive + $sheet)->ok(),
        'A completed order accepted the preview of a new receipt.');
    $order = readTool($client, 'inventorycheck_read_order_sheet', $sheet);
    check($receipt['orderSheetId'] === $draft['id'] && $order['sheet']['status'] === 'received'
        && (float)$order['lines'][0]['receivedQty'] === 2.0,
        'The reviewed receipt did not advance the exact native order line.');
    $tool = 'budgetcheck_link_procurement_receipt';
    $list = 'budgetcheck_list_procurement_receipt_links';
    $target = $document + $sheet + ['lineId' => $line, 'allocationId' => $fixture['allocationId'],
        'movementId' => $receipt['movementId'], 'requestKey' => 'procurement-verified-exact'];
    check(!$client->tool($tool, ['movementId' => $plain] + $target)->ok(), 'A plain stock movement was accepted as an order receipt.');
    $linked = writeTool($client, $tool, $target, true)['link'];
    check($linked['movementId'] === $receipt['movementId'] && $linked['allocationId'] === $fixture['allocationId']
        && readTool($client, $list, $document)['items'][0]['id'] === $linked['id'],
        'The cross-app link did not preserve both exact native IDs.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'inventorycheck', 'read', false);
    try {
        check(!$client->tool($list, $document)->ok(), 'The budget invoice exposed stock receipts after revoking the InventoryCheck grant.');
    } finally {
        $policy->setGrant($uid, 'inventorycheck', 'read', true);
    }
    if ($browserSeed) {
        return $fixture + ['linkId' => $linked['id'], 'lineId' => $line, 'orderSheetId' => $draft['id'],
            'movementId' => $receipt['movementId'], 'inventoryItemId' => $item, 'locationId' => $location];
    }
    $removed = writeTool($client, 'budgetcheck_detach_procurement_receipt', ['workspaceId' => $fixture['workspace'], 'linkId' => $linked['id'],
        'requestKey' => 'procurement-detach-exact', 'reason' => 'Synthetic attribution correction'], true)['link'];
    $history = readTool($client, 'inventorycheck_list_movement_history', ['itemId' => $item, 'locationId' => $location]);
    $after = readTool($client, 'budgetcheck_read_economic_document', $document)['document'];
    check($removed['id'] === $linked['id'] && $removed['state'] === 'detached'
        && array_column(readTool($client, $list, $document)['items'], 'state') === ['detached'] && count($history['items']) === 2
        && in_array($receipt['movementId'], array_column($history['items'], 'id'), true)
        && $after['expenseReferences'][0]['id'] === $fixture['allocationId'] && $after['expenseReferences'][0]['amountMinor'] === 4800,
        'Detaching the procurement relation changed stock or the booked expense allocation.');
    echo "InventoryCheck and BudgetCheck kept the original order receipt, invoice line and booked allocation through reviewed link and detach.\n";
    return [];
}

function verifyProjectBillingBatch(McpClient $client): void {
    $customer = writeTool($client, 'projectcheck_create_customer', ['name' => 'Bulk billing rehearsal customer'])['customer']['id'];
    $projectId = writeTool($client, 'projectcheck_create_project', ['name' => 'Bulk time billing rehearsal', 'customerId' => $customer,
        'totalBudget' => 2100, 'hourlyRate' => 125, 'costRateMode' => 'project_member',
    ])['project']['id'];
    $scope = ['projectId' => $projectId];
    writeTool($client, 'projectcheck_change_project_team_member', $scope + [
        'memberUserId' => $client->uid(), 'action' => 'add', 'role' => 'Manager', 'initialHourlyRate' => 28.5,
    ]);
    $make = static fn (string $description): int => writeTool($client, 'projectcheck_create_own_time_entry', $scope + [
        'date' => date('Y-m-d'), 'hours' => 1.25, 'description' => $description,
    ])['timeEntry']['id'];
    $first = $make('First exact batch entry');
    $second = $make('Second exact batch entry');
    $name = 'projectcheck_change_time_entry_billing_batch';
    $single = 'projectcheck_change_time_entry_billing_status';
    $entries = [['timeEntryId' => $second, 'expectedBillingStatus' => 'open'], ['timeEntryId' => $first, 'expectedBillingStatus' => 'open']];
    $args = $scope + ['entries' => $entries, 'targetBillingStatus' => 'invoiced'];
    check(!$client->tool($name, ['entries' => [$entries[0], $entries[0]]] + $args)->ok(), 'A batch accepted the same native entry twice.');
    $plan = readTool($client, $name, $args);
    check(array_column(array_column($plan['entries'], 'target'), 'timeEntryId') === [$first, $second],
        'The batch preview failed to preserve the exact sorted entry selection.');
    writeTool($client, $single, ['timeEntryId' => $second, 'expectedBillingStatus' => 'open', 'targetBillingStatus' => 'excluded']);
    $obsolete = $client->tool($name, $args + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']]);
    $mapper = Server::get(\OCA\ProjectCheck\Db\TimeEntryMapper::class);
    check((!$obsolete->ok() || ($obsolete->structured()['operation']['state'] ?? null) !== 'succeeded')
        && $mapper->find($first)->getBillingStatus() === 'open' && $mapper->find($second)->getBillingStatus() === 'excluded',
        'A stale entry allowed a partial billing batch.');
    writeTool($client, $single, ['timeEntryId' => $second, 'expectedBillingStatus' => 'excluded', 'targetBillingStatus' => 'open']);
    $billed = writeTool($client, $name, $args, true);
    check(array_column($billed['timeEntries'], 'id') === [$first, $second] && array_column($billed['timeEntries'], 'billingStatus') === ['invoiced', 'invoiced']
        && $billed['cashEventCreated'] === false && (float)$mapper->find($first)->getHours() === 1.25,
        'Confirming the batch lost native identities or changed economic facts.');
    echo "ProjectCheck exact billing batch rejected an obsolete entry without any partial update and replayed the same two identities.\n";
}

function verifyAcceptedProposalProject(McpClient $client, string $uid): void {
    $workspaceId = readTool($client, 'customercheck_list_workspaces')['workspaces'][0]['id'];
    $workspace = ['workspaceId' => $workspaceId];
    $company = writeTool($client, 'customercheck_create_company', $workspace + ['name' => 'Exact accepted proposal company', 'country' => 'ES'])['company'];
    $scope = $workspace + ['companyId' => $company['id']];
    $ownerName = 'Proposal report linked ProjectCheck customer';
    $owner = writeTool($client, 'projectcheck_create_customer', ['name' => $ownerName])['customer']['id'];
    $other = writeTool($client, 'projectcheck_create_customer', ['name' => 'Different project customer for proposal'])['customer']['id'];
    writeTool($client, 'customercheck_link_projectcheck_customer', $scope + ['existingPcCustomerId' => $owner]);
    $project = static fn (string $name, int $customer): int => writeTool($client, 'projectcheck_create_project', [
        'name' => $name, 'customerId' => $customer, 'totalBudget' => 2100, 'hourlyRate' => 125, 'costRateMode' => 'project_member',
    ])['project']['id'];
    $projectId = $project('Project for an accepted revision', $owner);
    $differentProjectId = $project('Project belonging to a different customer', $other);
    $proposalFields = ['pricingModel' => 'fixed', 'priceStatus' => 'agreed',
        'amountMinor' => 22300, 'currencyCode' => 'EUR', 'currencyDecimals' => 2, 'scope' => 'Synthetic service scope'];
    $proposal = writeTool($client, 'customercheck_create_commercial_proposal', $scope + ['stableKey' => 'accepted-revision-project-link'] + $proposalFields);
    $proposalScope = $scope + ['proposalId' => $proposal['id']];
    $accepted = writeTool($client, 'customercheck_accept_commercial_proposal_version', $proposalScope + ['revision' => 1]);
    $acceptance = $accepted['accepted']['id'];
    writeTool($client, 'customercheck_append_commercial_proposal_version', $proposalScope + ['expectedRevision' => 1, 'amountMinor' => 33100] + $proposalFields);
    $selection = $proposalScope + ['revision' => 1, 'acceptanceId' => $acceptance];
    $read = 'customercheck_read_accepted_proposal_project';
    $tool = 'customercheck_link_accepted_proposal_project';
    $linkArgs = $selection + ['projectId' => $projectId];
    check(readTool($client, $read, $selection)['link'] === null, 'A proposal implicitly acquired a project relation.');
    check(!$client->tool($tool, ['revision' => 2] + $linkArgs)->ok()
        && !$client->tool($tool, ['projectId' => $differentProjectId] + $linkArgs)->ok(),
        'An unaccepted revision or a project belonging to another customer could be linked.');
    $linked = writeTool($client, $tool, $linkArgs, true)['link'];
    $detail = readTool($client, $read, $selection)['link'];
    check($detail['id'] === $linked['id'] && $detail['projectId'] === $projectId
        && $detail['acceptanceId'] === $acceptance && $detail['revision'] === 1,
        'The proposal lost its exact accepted revision, acceptance or project identity.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'projectcheck', 'read', false);
    try {
        check(!$client->tool($read, $selection)->ok(), 'Revoking the ProjectCheck read grant exposed the project relation.');
    } finally {
        $policy->setGrant($uid, 'projectcheck', 'read', true);
    }
    $detach = $scope + ['linkId' => $linked['id'], 'expectedVersion' => $linked['version'], 'reason' => 'Synthetic reviewed detach'];
    $removed = writeTool($client, 'customercheck_detach_accepted_proposal_project', $detach, true)['link'];
    $same = readTool($client, $read, $selection)['link'];
    check($removed['id'] === $linked['id'] && $same['state'] === 'detached'
        && $same['detachReason'] === 'Synthetic reviewed detach' && count($same['events']) === 2
        && readTool($client, 'projectcheck_read_project', ['projectId' => $projectId])['project']['id'] === $projectId,
        'Detaching destroyed acceptance history, project identity or the native relation audit.');
    echo "CustomerCheck and ProjectCheck preserved the linked accepted revision and its native relationship history.\n";
}

function verifyCommercialDossier(McpClient $client, string $uid, bool $baseOnly = false, bool $audit = false, bool $browserSeed = false): array {
    $workspace = ['workspaceId' => readTool($client, 'customercheck_list_workspaces')['workspaces'][0]['id']];
    Server::get(\OCA\CustomerCheck\Service\WorkspaceService::class)
        ->addMember($workspace['workspaceId'], $uid, 'manager', false, $uid);
    $company = static fn (string $name): array => $workspace + ['companyId' => writeTool($client, 'customercheck_create_company',
        $workspace + ['name' => $name, 'country' => 'ES'])['company']['id']];
    $scope = $company('Synthetic commercial dossier');
    $other = $company('Unrelated synthetic company');
    $dealId = writeTool($client, 'customercheck_create_deal', $scope + ['title' => 'Dossier opportunity'])['deal']['id'];
    $foreign = writeTool($client, 'customercheck_create_deal', $other + ['title' => 'Foreign opportunity'])['deal']['id'];
    $activity = writeTool($client, 'customercheck_create_activity', $scope + [
        'type' => 'todo', 'title' => 'Call after review', 'dueDate' => gmdate('Y-m-d'), 'dealId' => $dealId,
    ])['activity']['id'];
    $fields = ['pricingModel' => 'fixed', 'priceStatus' => 'agreed', 'amountMinor' => 22300, 'currencyCode' => 'EUR', 'currencyDecimals' => 2];
    $proposalId = writeTool($client, 'customercheck_create_commercial_proposal', $scope + ['stableKey' => 'dossier-proposal'] + $fields)['id'];
    $proposal = $scope + ['proposalId' => $proposalId];
    if ($baseOnly) {
        $base = readTool($client, 'customercheck_read_commercial_dossier', $scope + ['limit' => 1])['sections'];
        check($base['opportunities']['items'][0]['id'] === $dealId && $base['activities']['items'][0]['id'] === $activity
            && $base['proposals']['items'][0]['id'] === $proposalId && $base['opportunityLinks'] === ['status' => 'unavailable'],
            'The base dossier lost existing records or presented an unavailable companion as empty.');
        if ($browserSeed) {
            $acceptance = writeTool($client, 'customercheck_accept_commercial_proposal_version', $proposal + ['revision' => 1])['accepted']['id'];
            return $scope + ['dealId' => $dealId, 'activityId' => $activity, 'proposalId' => $proposalId, 'acceptanceId' => $acceptance];
        }
        echo "Commercial dossier returned the authorized company records and identified the missing relationship companion.\n";
        return [];
    }
    $opportunityTool = 'customercheck_link_proposal_opportunity';
    check(!$client->tool($opportunityTool, $proposal + ['dealId' => $foreign])->ok(), 'A foreign opportunity entered this company dossier.');
    $opportunity = writeTool($client, $opportunityTool, $proposal + ['dealId' => $dealId], true)['link'];

    $acceptance = writeTool($client, 'customercheck_accept_commercial_proposal_version', $proposal + ['revision' => 1])['accepted']['id'];
    writeTool($client, 'customercheck_append_commercial_proposal_version', $proposal + ['expectedRevision' => 1, 'amountMinor' => 33100] + $fields);
    $accepted = $proposal + ['revision' => 1, 'acceptanceId' => $acceptance];
    $customer = writeTool($client, 'projectcheck_create_customer', ['name' => 'Project dossier customer'])['customer']['id'];
    writeTool($client, 'customercheck_link_projectcheck_customer', $scope + ['existingPcCustomerId' => $customer]);
    $projectId = writeTool($client, 'projectcheck_create_project', ['name' => 'Dossier project', 'customerId' => $customer,
        'totalBudget' => 2100, 'hourlyRate' => 125, 'costRateMode' => 'project_member',
    ])['project']['id'];
    writeTool($client, 'customercheck_link_accepted_proposal_project', $accepted + ['projectId' => $projectId]);
    $contract = writeTool($client, 'contractcheck_create_contract_draft', ['title' => 'Dossier contract', 'type' => 'service'])['contract']['id'];
    $target = $accepted + ['contractId' => $contract];
    $contractTool = 'customercheck_link_accepted_proposal_contract';
    check(!$client->tool($contractTool, ['revision' => 2] + $target)->ok(), 'The current unaccepted revision acquired a contract.');
    $contractLink = writeTool($client, $contractTool, $target, true)['link'];
    $file = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('contract-dossier-original.txt', 'Synthetic contract evidence');
    writeTool($client, 'contractcheck_link_document', ['contractId' => $contract, 'fileId' => $file->getId(), 'kind' => 'contract']);

    $dossierTool = 'customercheck_read_commercial_dossier';
    $report = readTool($client, $dossierTool, $scope + ['limit' => 1]);
    $sections = $report['sections'];
    check($report['company']['id'] === $scope['companyId'] && $sections['opportunities']['items'][0]['id'] === $dealId
        && $sections['activities']['items'][0]['id'] === $activity && $sections['proposals']['items'][0]['id'] === $proposalId
        && $sections['opportunityLinks']['items'][0]['id'] === $opportunity['id'],
        'The dossier did not return the exact commercial records and opportunity relation.');
    check($sections['projects']['items'][0]['project']['id'] === $projectId
        && $sections['contracts']['items'][0]['contract']['id'] === $contract
        && $sections['contracts']['items'][0]['acceptanceId'] === $acceptance
        && str_contains(json_encode($sections['contracts']['items'][0]['documents'], JSON_THROW_ON_ERROR), 'contract-dossier-original.txt'),
        'The dossier missed the earlier accepted revision, connected project, contract or its Files evidence.');

    $grants = Server::get(GrantPolicy::class);
    $grants->setGrant($uid, 'files', 'read', false);
    try {
        $restricted = readTool($client, $dossierTool, $scope)['sections']['contracts'];
        check($restricted['items'][0]['documents'] === ['status' => 'unavailable'],
            'The dossier disclosed contract evidence outside the current Files grant.');
    } finally {
        $grants->setGrant($uid, 'files', 'read', true);
    }
    if ($browserSeed) {
        return $scope + ['id' => $scope['companyId'], 'contractLinkId' => $contractLink['id'], 'contractId' => $contract,
            'opportunityId' => $dealId, 'projectId' => $projectId, 'acceptanceId' => $acceptance];
    }
    $contractDetach = $scope + ['linkId' => $contractLink['id'], 'expectedVersion' => $contractLink['version'], 'reason' => 'Synthetic review'];
    writeTool($client, 'customercheck_detach_accepted_proposal_contract', $contractDetach, true);
    check(readTool($client, $dossierTool, $scope)['sections']['contracts']['items'] === []
        && readTool($client, 'contractcheck_read_contract', ['id' => $contract])['contract']['id'] === $contract,
        'Detaching the dossier relation changed the original contract.');
    if ($audit) {
        $auditScope = $scope + ['linkId' => $contractLink['id'], 'kind' => 'contract'];
        $history = readTool($client, 'customercheck_read_dossier_link_history', $auditScope);
        check($history['state'] === 'detached' && count($history['events']) === 2
            && $history['events'][0]['actorUid'] === $uid && $history['events'][1]['reason'] === $contractDetach['reason']
            && $history['contractId'] === $contract && $history['acceptedRevision'] === 1,
            'The linked contract audit did not preserve the two lifecycle events or their actor and reason.');
        $setContractRead = static function (string $decision) use ($uid): void {
            Server::get(PolicyTransaction::class)->runInternal([$uid], static fn () => null, static function () use ($uid, $decision): bool {
                Server::get(ToolGrantsMapper::class)->set('user', $uid, 'contractcheck_read_contract', $decision);
                return true;
            });
        };
        $setContractRead('deny');
        try {
            check(!$client->tool('contractcheck_read_contract', ['id' => $contract])->ok()
                && !$client->tool('customercheck_read_dossier_link_history', $auditScope)->ok(),
                'The audit disclosed a contract history after the source tool was denied.');
        } finally {
            $setContractRead('allow');
        }
    }
    echo "Commercial dossier preserved the opportunity, accepted revision, project, contract and authorized original, and hid revoked evidence.\n";
    return [];
}

function verifyProjectPricingReport(McpClient $client): void {
    $customer = writeTool($client, 'projectcheck_create_customer', ['name' => 'Unpriced project report customer'])['customer']['id'];
    $external = static fn (string $name): int => writeTool($client, 'projectcheck_create_project', [
        'name' => $name, 'customerId' => $customer, 'totalBudget' => 2100, 'hourlyRate' => 125, 'costRateMode' => 'project_member',
    ])['project']['id'];
    $first = $external('Unpriced fixture first');
    $second = $external('Unpriced fixture second');
    $free = $external('Unpriced fixture explicit gratuity');
    writeTool($client, 'projectcheck_update_commercial_price', ['projectId' => $free, 'status' => 'free'], true);
    writeTool($client, 'projectcheck_create_internal_project', ['name' => 'Internal work without a quote']);
    $tool = 'projectcheck_list_projects_without_commercial_price';
    $a = readTool($client, $tool, ['limit' => 1]);
    $b = readTool($client, $tool, ['limit' => 1, 'afterId' => $a['nextAfterId']]);
    check(array_column($a['items'], 'id') === [$first] && array_column($b['items'], 'id') === [$second]
        && $a['coverage'] === 'page_incomplete' && $b['nextAfterId'] === null
        && $a['items'][0]['commercialPrice']['amount'] === null
        && str_contains($a['items'][0]['source']['url'], '/projectcheck/')
        && $b['items'][0]['reason'] === 'commercial_price_unknown',
        'Project price follow-up skipped a native project or inferred an unknown price from its budget.');
    writeTool($client, 'projectcheck_update_commercial_price', ['projectId' => $first, 'status' => 'agreed',
        'priceType' => 'fixed', 'amount' => '125.00', 'currency' => 'EUR']);
    check(array_column(readTool($client, $tool)['items'], 'id') === [$second], 'The quote report kept a resolved native project.');
    echo "ProjectCheck reports paged external projects with unknown price and excludes internal projects, gratuity and confirmed prices.\n";
}

function verifyCrmCustomerLink(McpClient $client, string $uid): void {
    $workspaceId = readTool($client, 'customercheck_list_workspaces')['workspaces'][0]['id'];
    $workspace = ['workspaceId' => $workspaceId];
    $company = writeTool($client, 'customercheck_create_company', $workspace + ['name' => 'CRM relationship company', 'country' => 'ES'])['company'];
    $scope = $workspace + ['companyId' => $company['id']];
    $read = 'customercheck_read_projectcheck_customer_link';
    $link = 'customercheck_link_projectcheck_customer';
    $detach = 'customercheck_unlink_projectcheck_customer';
    $name = 'Relationship target company';
    $target = writeTool($client, 'projectcheck_create_customer', ['name' => $name])['customer']['id'];
    $other = writeTool($client, 'projectcheck_create_customer', ['name' => 'Different ProjectCheck company'])['customer']['id'];
    check(readTool($client, $read, $scope)['linkState'] === 'not_linked', 'A CRM relationship existed before it was confirmed.');
    writeTool($client, $link, $scope + ['existingPcCustomerId' => $target], true);
    $current = readTool($client, $read, $scope);
    check($current['linkState'] === 'linked' && $current['projectcheckCustomer']['id'] === $target
        && $current['projectcheckCustomer']['name'] === $name,
        'The CRM link did not preserve the exact other-app identity.');
    check(!$client->tool($link, $scope + ['existingPcCustomerId' => $other])->ok()
        && !$client->tool($detach, $scope + ['expectedPcCustomerId' => $other])->ok(),
        'An implicit replacement or obsolete detach was accepted.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'projectcheck', 'link_customer', false);
    try {
        check(!$client->tool($read, $scope)->ok() && !$client->tool($detach, $scope + ['expectedPcCustomerId' => $target])->ok(),
            'Revoking the ProjectCheck grant allowed cross-app link access.');
    } finally {
        $policy->setGrant($uid, 'projectcheck', 'link_customer', true);
    }
    writeTool($client, $detach, $scope + ['expectedPcCustomerId' => $target], true);
    check(readTool($client, $read, $scope)['linkState'] === 'not_linked'
        && readTool($client, 'projectcheck_search_customers', ['query' => $name])['items'][0]['id'] === $target,
        'Detaching the native CRM reference deleted or replaced the ProjectCheck customer.');
    echo "CustomerCheck linked, read and detached a native ProjectCheck customer under both grants, preserving the original customer.\n";
}

function seedCashBrowser(McpClient $client): array {
    $date = new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid'));
    $today = $date->format('Y-m-d');
    $id = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Browser cash schedule rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $id];
    $account = writeTool($client, 'budgetcheck_create_treasury_account', $scope + [
        'name' => 'Browser operating cash', 'scope' => 'common', 'openingBalanceMinor' => 10000,
        'openingEffectiveDate' => $today, 'currencyCode' => 'EUR',
    ])['account']['id'];
    $event = writeTool($client, 'budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => 'cash-ui-posted', 'eventKind' => 'receipt', 'eventDate' => $today,
        'toAccountId' => $account, 'amountMinor' => 1300, 'concept' => 'Separate confirmed browser cash event',
    ])['event']['id'];
    return ['id' => $id, 'accountId' => $account, 'eventId' => $event, 'today' => $today,
        'expectedDate' => $date->modify('+3 days')->format('Y-m-d')];
}

function verifyCashCommitmentOutlook(McpClient $client): void {
    $date = new DateTimeImmutable('today', new DateTimeZone('Europe/Madrid'));
    $today = $date->format('Y-m-d');
    $tomorrow = $date->modify('+1 day')->format('Y-m-d');
    $nextWeek = $date->modify('+7 days')->format('Y-m-d');
    $workspaceId = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Cash outlook rehearsal', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspaceId];
    $account = static fn (string $name, string $type, int $balance): int => writeTool($client, 'budgetcheck_create_treasury_account', $scope + [
        'name' => $name, 'scope' => $type, 'openingBalanceMinor' => $balance, 'openingEffectiveDate' => $today, 'currencyCode' => 'EUR',
    ])['account']['id'];
    $common = $account('Common cash outlook', 'common', 10000);
    $personal = $account('Personal account outside outlook', 'personal', 9999);
    $tool = 'budgetcheck_create_cash_commitment';
    $outlook = 'budgetcheck_read_treasury_cash_outlook';
    $income = $scope + ['accountId' => $common, 'direction' => 'inflow', 'amountMinor' => 1300,
        'commitmentIdentity' => 'cash-outlook-confirmed-income', 'expectedDate' => $tomorrow];
    $expenses = $scope + ['accountId' => $common, 'direction' => 'outflow', 'amountMinor' => 230,
        'commitmentIdentity' => 'cash-outlook-confirmed-expense', 'expectedDate' => $nextWeek];
    check(!$client->tool($tool, ['accountId' => $personal] + $income)->ok(), 'A personal account was accepted into common cash commitments.');
    $incoming = writeTool($client, $tool, $income, true)['commitment'];
    $outgoing = writeTool($client, $tool, $expenses, true)['commitment'];
    $early = readTool($client, $outlook, $scope);
    check($early['recordedCashByCurrency'][0]['recordedBalanceMinor'] === 10000 && $early['projectionComplete'] === true
        && $early['projectionByCurrency'][0]['scheduledNetMinor'] === 1070 && $early['projectionByCurrency'][0]['projectedBalanceMinor'] === 11070
        && $early['projectionByCurrency'][0]['throughDate'] === $nextWeek,
        'The cash projection combined personal cash, P&L or the wrong commitment amount.');
    $first = readTool($client, $outlook, $scope + ['limit' => 1]);
    check($first['hasMore'] && $first['nextAfterId'] === $incoming['id'] && $first['projectionByCurrency'] === null,
        'An incomplete page asserted a global future cash balance.');
    $unknown = writeTool($client, $tool, ['amountMinor' => 100, 'expectedDate' => null,
        'commitmentIdentity' => 'cash-outlook-date-unknown'] + $expenses, true)['commitment'];
    $missing = readTool($client, $outlook, $scope);
    check($missing['unknownDateCountOnPage'] === 1 && $missing['projectionByCurrency'] === null,
        'The report imputed a date to an unconfirmed commitment.');
    $withdrawn = writeTool($client, 'budgetcheck_cancel_cash_commitment', $scope + ['commitmentId' => $unknown['id'],
        'expectedVersion' => $unknown['version'], 'reason' => 'Synthetic expectation withdrawn'], true)['commitment'];
    check($withdrawn['state'] === 'cancelled' && $withdrawn['cancelledBy'] === $client->uid(),
        'Cancellation failed to preserve the native expectation and audit identity.');
    $posted = writeTool($client, 'budgetcheck_record_treasury_event', $scope + [
        'eventIdentity' => 'cash-outlook-posted-income', 'eventKind' => 'receipt', 'eventDate' => $today,
        'toAccountId' => $common, 'amountMinor' => 1300, 'concept' => 'Actual cash posted separately',
    ])['event']['id'];
    $ambiguous = readTool($client, $outlook, $scope);
    check($ambiguous['recordedCashByCurrency'][0]['recordedBalanceMinor'] === 11300
        && $ambiguous['projectionByCurrency'] === null && $ambiguous['items'][0]['dueState'] === 'possible_actual_match',
        'A possible existing receipt was counted again in projected cash.');
    $selection = $scope + ['commitmentId' => $incoming['id'], 'expectedVersion' => $incoming['version'], 'eventId' => $posted];
    $preview = readTool($client, 'budgetcheck_resolve_cash_commitment', $selection);
    check($preview['expectedDate'] === $tomorrow && $preview['actualEvent']['eventDate'] === $today
        && $preview['dateMatchesExpected'] === false, 'The review lost the difference between expected and actual dates.');
    $resolved = writeTool($client, 'budgetcheck_resolve_cash_commitment', $selection, true)['commitment'];
    $final = readTool($client, $outlook, $scope);
    $read = readTool($client, 'budgetcheck_read_cash_commitment', $scope + ['commitmentId' => $incoming['id']]);
    check($resolved['resolvedEventId'] === $posted && $resolved['expectedDate'] === $tomorrow && $resolved['resolvedEventDate'] === $today
        && $final['projectionByCurrency'][0]['projectedBalanceMinor'] === 11070 && array_column($final['items'], 'id') === [$outgoing['id']]
        && array_column($read['history'], 'action') === ['accepted', 'resolved'],
        'Resolution changed expected history or double counted the same posted event.');
    $events = readTool($client, 'budgetcheck_list_treasury_events', $scope + ['accountId' => $common]);
    check(array_column($events['items'], 'id') === [$posted]
        && readTool($client, 'budgetcheck_list_transactions', $scope + ['from' => $today, 'to' => $today])['transactions'] === [],
        'The outlook, cancellation or resolution wrote cash or a ledger movement.');
    echo "BudgetCheck separated recorded and future cash, withheld incomplete projections, and resolved the exact posted event with both dates and unchanged history.\n";
}

function verifyInventoryAssetFiles(McpClient $client, string $uid): void {
    $fixture = seedInventoryAsset($client);
    $scope = ['assetKey' => $fixture['key']];
    $home = Server::get(IRootFolder::class)->getUserFolder($uid);
    $invoice = $home->newFile('asset-acquisition-original.txt', 'Synthetic acquisition file');
    $warranty = $home->newFile('asset-warranty-original.txt', 'Synthetic original warranty');
    $tool = 'inventorycheck_link_asset_file';
    $list = 'inventorycheck_list_asset_files';
    $read = 'inventorycheck_read_asset_file';
    $arguments = $scope + ['expectedRevision' => 1, 'fileId' => $invoice->getId(), 'role' => 'acquisition_invoice'];
    $plan = readTool($client, $tool, $arguments);
    $invoice->putContent('Synthetic revised acquisition file');
    $obsolete = $client->tool($tool, $arguments + [
        'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
    ]);
    check((!$obsolete->ok() || ($obsolete->structured()['operation']['state'] ?? null) !== 'succeeded')
        && readTool($client, $list, $scope)['items'] === [], 'A replaced asset original was linked from an obsolete preview.');
    $linked = writeTool($client, $tool, $arguments, true);
    $first = $linked['fileLink']['id'];
    $second = writeTool($client, $tool, $scope + ['expectedRevision' => $linked['asset']['revision'],
        'fileId' => $warranty->getId(), 'role' => 'warranty'], true);
    $page = readTool($client, $list, $scope + ['limit' => 1]);
    check($page['items'][0]['fileId'] === $invoice->getId() && $page['nextAfterId'] === $first,
        'The acquisition reference or its cursor changed.');
    $next = readTool($client, $list, $scope + ['limit' => 1, 'afterId' => $page['nextAfterId']]);
    check($next['items'][0]['fileId'] === $warranty->getId() && $next['items'][0]['role'] === 'warranty',
        'The warranty record was missing from the next native page.');
    $invoice->putContent('Synthetic changed acquisition original after linking');
    check(readTool($client, $read, $scope + ['fileLinkId' => $first])['fileLink']['freshness'] === 'stale',
        'Changing the original silently replaced the reviewed asset source.');
    $writer = Server::get(\OCA\Mcp\Access\ResourceScope\ResourceScopeWriter::class);
    $state = Server::get(\OCA\Mcp\Db\PolicyStateMapper::class);
    $private = $home->newFolder('Asset evidence narrowed sandbox');
    $writer->setResourceScope($state->state()['revision'], $uid, $uid, 'files', [(string)$private->getId()]);
    try {
        check(readTool($client, $list, $scope)['items'] === [] && !$client->tool($read, $scope + ['fileLinkId' => $first])->ok(),
            'The asset reference exposed a Files original outside the current MCP scope.');
        $detached = writeTool($client, 'inventorycheck_detach_asset_file', $scope + [
            'expectedRevision' => $second['asset']['revision'], 'fileLinkId' => $first, 'reason' => 'Synthetic revised evidence',
        ], true);
        check($detached['fileLink']['state'] === 'detached' && !isset($detached['fileLink']['fileId']),
            'The detach response disclosed the original without Files access.');
    } finally {
        $writer->setResourceScope($state->state()['revision'], $uid, $uid, 'files', null);
    }
    $final = readTool($client, $read, $scope + ['fileLinkId' => $first])['fileLink'];
    check($final['id'] === $first && $final['state'] === 'detached' && $detached['stockMovementCreated'] === false
        && $invoice->getContent() === 'Synthetic changed acquisition original after linking',
        'Removing the asset reference lost history or altered the original.');
    echo "InventoryCheck verified native invoice and warranty references, stale Files evidence, scoped visibility and a replayable detach.\n";
}

function verifyProjectOnboarding(McpClient $client): void {
    $tool = 'projectcheck_onboard_customer_project';
    $form = ['newCustomerName' => 'Onboarding fixture customer', 'projectName' => 'Onboarding fixture delivery',
        'email' => 'fixture@example.invalid', 'costRateMode' => 'employee'];
    $created = writeTool($client, $tool, $form, true);
    $customer = $created['customer']['id'];
    $project = $created['project']['id'];
    $detail = readTool($client, 'projectcheck_read_project', ['projectId' => $project])['project'];
    check($created['customer']['created'] === true && $detail['customer']['id'] === $customer,
        'Customer onboarding did not create an exact linked native project and customer.');
    check(!$client->tool($tool, ['customerId' => $customer] + $form)->ok(), 'Onboarding accepted both customer selection modes.');
    $duplicate = ['projectName' => 'Duplicate fixture delivery'] + $form;
    $plan = readTool($client, $tool, $duplicate);
    $response = $client->tool($tool, $duplicate + [
        'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
    ]);
    check(($response->structured()['operation']['state'] ?? null) !== 'succeeded',
        'A duplicate name silently associated an existing customer.');
    $rollback = ['newCustomerName' => 'Onboarding rollback fixture', 'projectName' => 'Over-capacity fixture',
        'totalBudget' => 9_000_000_000_000_000];
    $rollbackPlan = readTool($client, $tool, $rollback);
    $overflow = $client->tool($tool, $rollback + [
        'confirm' => true, 'plan_state' => $rollbackPlan['plan_state'], 'operation_id' => $rollbackPlan['operation_id'],
    ]);
    $customers = Server::get(\OCA\ProjectCheck\Service\CustomerService::class);
    check(($overflow->structured()['operation']['state'] ?? null) !== 'succeeded'
        && $customers->searchCustomersForUser($client->uid(), $rollback['newCustomerName']) === [],
        'A rejected project insert left an orphan customer or a succeeded operation.');
    $second = writeTool($client, $tool, ['customerId' => $customer, 'projectName' => 'Existing customer fixture delivery'], true);
    check($second['customer']['created'] === false && $second['customer']['id'] === $customer && $second['project']['id'] !== $project,
        'Explicit reuse changed the customer identity or recreated the first project.');
    echo "ProjectCheck customer and project onboarding recovered exact IDs, reused a selected customer and rejected a duplicate name.\n";
}

/** One controlled concurrency case inside the serial rehearsal. */
function concurrentTrackedIssues(string $uid, array $movement): void {
    $credential = LoginFactory::basic($uid);
    $client = new McpClient($credential);
    $multi = curl_multi_init();
    $requests = [];
    $tool = 'inventorycheck_post_stock_movement';
    try {
        foreach (['First pick attempt', 'Second pick attempt'] as $label) {
            $input = ['reason' => $label] + $movement;
            $plan = readTool($client, $tool, $input);
            $input += ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
            $handle = curl_init(Http::BASE . '/index.php/apps/mcp/');
            curl_setopt_array($handle, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => [
                    'Authorization: ' . $credential->authorization(),
                    'Content-Type: application/json',
                    'Accept: application/json, text/event-stream',
                ],
                CURLOPT_POSTFIELDS => json_encode([
                    'jsonrpc' => '2.0', 'id' => count($requests) + 1, 'method' => 'tools/call',
                    'params' => ['name' => $tool, 'arguments' => $input],
                ], JSON_THROW_ON_ERROR),
            ]);
            $requests[] = $handle;
            curl_multi_add_handle($multi, $handle);
        }
        do {
            $code = curl_multi_exec($multi, $pending);
            check($code === CURLM_OK, 'The fixture could not issue the parallel stock requests.');
            if ($pending > 0) {
                curl_multi_select($multi, 1);
            }
        } while ($pending > 0);
        $applied = 0;
        foreach ($requests as $handle) {
            check(curl_errno($handle) === 0 && curl_getinfo($handle, CURLINFO_RESPONSE_CODE) === 200,
                'A concurrent stock request did not reach the MCP server.');
            $body = json_decode(curl_multi_getcontent($handle), true, flags: JSON_THROW_ON_ERROR);
            $applied += ($body['result']['structuredContent']['operation']['state'] ?? null) === 'succeeded' ? 1 : 0;
        }
        check($applied === 1, 'Two simultaneous requests were able to both consume or both lose a single available serial.');
    } finally {
        foreach ($requests as $handle) {
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);
    }
}

function verifyInventoryTracking(McpClient $client, string $uid): void {
    $move = 'inventorycheck_post_stock_movement';
    $transfer = 'inventorycheck_transfer_stock';
    $location = static fn (string $code): int => writeTool($client, 'inventorycheck_create_location', [
        'code' => $code, 'name' => $code, 'kind' => 'warehouse',
    ])['id'];
    $source = $location('TRACK-SOURCE');
    $destination = $location('TRACK-DESTINATION');
    $item = static fn (string $mode): int => writeTool($client, 'inventorycheck_create_item', [
        'sku' => 'TRACK-' . strtoupper($mode), 'name' => 'Tracked ' . $mode, 'uom' => 'pcs', 'trackMode' => $mode,
    ])['id'];
    $lot = $item('lot');
    $serial = $item('serial');
    $lots = Server::get(\OCA\InventoryCheck\Service\LotService::class);
    $qty = static function (int $id, int $at, string $code) use ($lots, $uid): int {
        $rows = array_column($lots->lotsWithStock($uid, $id, $at), null, 'lotCode');
        return $rows[$code]['qty'] ?? 0;
    };
    $serialUnit = \OCA\InventoryCheck\Service\QtyScale::serialUnit(Server::get(\OCP\IConfig::class));
    $reject = static function (string $tool, array $args) use ($client): void {
        $plan = readTool($client, $tool, $args);
        $reply = $client->tool($tool, $args + [
            'confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id'],
        ]);
        check(($reply->structured()['operation']['state'] ?? null) !== 'succeeded', 'An invalid tracked move succeeded.');
    };
    $lotScope = ['itemId' => $lot, 'locationId' => $source];
    writeTool($client, $move, $lotScope + ['direction' => 'receive', 'quantity' => 3, 'lotCode' => 'ALPHA']);
    writeTool($client, $move, $lotScope + ['direction' => 'receive', 'quantity' => 4, 'lotCode' => 'BETA']);
    $reject($move, $lotScope + ['direction' => 'issue', 'quantity' => 4, 'lotCode' => 'ALPHA']);
    $reject($transfer, ['itemId' => $lot, 'fromLocationId' => $source, 'toLocationId' => $destination, 'quantity' => 1, 'lotCode' => 'GHOST']);
    $leg = writeTool($client, $transfer, ['itemId' => $lot, 'fromLocationId' => $source, 'toLocationId' => $destination,
        'quantity' => 2, 'lotCode' => 'ALPHA'], true);
    check($leg['outMovementId'] !== $leg['inMovementId'] && $qty($lot, $source, 'ALPHA') === $serialUnit
        && $qty($lot, $destination, 'ALPHA') === 2 * $serialUnit && $qty($lot, $source, 'BETA') === 4 * $serialUnit,
        'The lot transfer altered a different lot or quantity.');
    $serialScope = ['itemId' => $serial, 'locationId' => $source];
    writeTool($client, $move, $serialScope + ['direction' => 'receive', 'quantity' => 1, 'lotCode' => 'SERIAL-1']);
    writeTool($client, $move, ['locationId' => $destination] + $serialScope + ['direction' => 'receive', 'quantity' => 1, 'lotCode' => 'SERIAL-2']);
    $reject($move, ['locationId' => $destination] + $serialScope + ['direction' => 'receive', 'quantity' => 1, 'lotCode' => 'SERIAL-1']);
    $reject($move, ['locationId' => $destination] + $serialScope + ['direction' => 'issue', 'quantity' => 1, 'lotCode' => 'SERIAL-1']);
    writeTool($client, $transfer, ['itemId' => $serial, 'fromLocationId' => $source, 'toLocationId' => $destination,
        'quantity' => 1, 'lotCode' => 'SERIAL-1'], true);
    writeTool($client, $move, ['locationId' => $destination] + $serialScope + ['direction' => 'issue', 'quantity' => 1, 'lotCode' => 'SERIAL-1']);
    check($qty($serial, $source, 'SERIAL-1') === 0 && $qty($serial, $destination, 'SERIAL-1') === 0
        && $qty($serial, $destination, 'SERIAL-2') === $serialUnit,
        'The serial flows changed the wrong item code or allowed duplicate stock.');
    concurrentTrackedIssues($uid, ['locationId' => $destination] + $serialScope
        + ['direction' => 'issue', 'quantity' => 1, 'lotCode' => 'SERIAL-2']);
    check($qty($serial, $destination, 'SERIAL-2') === 0, 'Concurrent withdrawal left the serial in the location.');
    $tracked = 'inventorycheck_list_tracked_stock_at_location';
    $a = readTool($client, $tracked, $lotScope + ['limit' => 1]);
    $b = readTool($client, $tracked, $lotScope + ['limit' => 1, 'afterCode' => $a['nextAfterCode']]);
    $c = readTool($client, $tracked, ['locationId' => $destination] + $lotScope);
    check(array_column($a['items'], 'lotCode') === ['ALPHA'] && (string)$a['items'][0]['quantity'] === '1'
        && $a['nextAfterCode'] === 'ALPHA' && array_column($b['items'], 'lotCode') === ['BETA']
        && $b['nextAfterCode'] === null && array_column($c['items'], 'lotCode') === ['ALPHA']
        && $c['scope']['locationId'] === $destination,
        'Tracked location paging skipped a code, skipped its cursor or disclosed another location.');
    $locationAcl = Server::get(\OCA\InventoryCheck\Service\LocationAclService::class);
    $locationAcl->setEnabled(true);
    try {
        try {
            $lots->lotsWithStockAtLocationPage('fixture-party', $lot, $source);
            $denied = false;
        } catch (\OCA\InventoryCheck\Exception\NotFoundException) {
            $denied = true;
        }
        check($denied, 'Native tracked-stock paging disclosed a location outside the actor ACL.');
    } finally {
        $locationAcl->setEnabled(false);
    }
    echo "InventoryCheck native balances and MCP preserved exact lot/serial location, signed paged quantities, movements and lost-response replay.\n";
}

function verifyInventoryOperations(McpClient $client, string $uid): void {
    $location = writeTool($client, 'inventorycheck_create_location', [
        'code' => 'INVENTORY-OPERATIONS', 'name' => 'Operations fixture', 'kind' => 'warehouse',
    ])['id'];
    $config = Server::get(\OCP\IConfig::class);
    $units = static fn (int $quantity): int => \OCA\InventoryCheck\Service\QtyScale::toStorage($config, $quantity);
    $item = writeTool($client, 'inventorycheck_create_item', [
        'sku' => 'PLAN-FIXTURE', 'name' => 'Planned coffee fixture', 'uom' => 'kg',
        'reorderLevel' => 3, 'targetStock' => 4, 'orderPackQty' => 2, 'orderPackPriceMinor' => 900,
        'lastPriceMinor' => 575, 'supplierName' => 'Fixture supplier', 'supplierLeadDays' => 7,
    ], true)['id'];
    $itemData = readTool($client, 'inventorycheck_read_item', ['itemId' => $item]);
    check($itemData['supplierName'] === 'Fixture supplier' && (float)$itemData['orderPackQty'] === 2.0
        && $itemData['orderPackPriceMinor'] === 900 && $itemData['currencyCode'] === null,
        'The native item did not retain the exact restock and supplier details.');
    $scope = ['locationId' => $location, 'itemId' => $item];
    writeTool($client, 'inventorycheck_post_stock_movement', $scope + ['direction' => 'receive', 'quantity' => 1]);
    $before = readTool($client, 'inventorycheck_list_movement_history', $scope)['items'];
    $restock = readTool($client, 'inventorycheck_list_replenishment_plan', ['limit' => 100]);
    $candidate = array_values(array_filter($restock['items'], static fn (array $row): bool => $row['item']['id'] === $item));
    check($restock['estimateType'] === 'native_replenishment_planning_estimate' && $restock['currencyCode'] === null
        && count($candidate) === 1 && (float)$candidate[0]['estimate']['suggestedQty'] >= 3.0
        && $candidate[0]['estimate']['estLineCostMinor'] === 1800, 'Replenishment did not preserve the native packaging and estimate semantics.');

    $services = Server::get(\OCA\InventoryCheck\Service\ReservationService::class);
    $from = time() + 3600;
    $reservation = $services->create($uid, $item, $location, $units(1), $from, $from + 3600, null, 'Synthetic inventory reservation');
    $id = (int)$reservation->getId();
    $beforeReservation = readTool($client, 'inventorycheck_read_reservation', ['reservationId' => $id]);
    $reservations = readTool($client, 'inventorycheck_list_reservations', ['itemId' => $item]);
    check($beforeReservation['reservation']['status'] === 'reserved'
        && array_column($reservations['items'], 'id') === [$id], 'The actual native reservation was not visible through both tools.');
    $cancelled = writeTool($client, 'inventorycheck_cancel_reservation', ['reservationId' => $id], true)['reservation'];
    check($cancelled['id'] === $id && $cancelled['status'] === 'cancelled'
        && readTool($client, 'inventorycheck_list_loans')['loans'] === []
        && readTool($client, 'inventorycheck_list_movement_history', $scope)['items'] === $before,
        'Cancelling the reservation or reading the estimate changed the stock or loan ledger.');
    $cleared = writeTool($client, 'inventorycheck_update_item', [
        'itemId' => $item, 'orderPackPriceMinor' => null, 'orderPackQty' => null, 'supplierName' => null,
    ], true)['record'];
    check($cleared['orderPackQty'] === null && $cleared['orderPackPriceMinor'] === null && $cleared['supplierName'] === null
        && $cleared['lastPriceMinor'] === 575 && $cleared['supplierLeadDays'] === 7,
        'Clearing unknown pack fields lost existing independent item data.');
    echo "InventoryCheck native replenishment estimate used exact packs; reservation cancellation replayed without consuming stock and loans remained separate.\n";
}

function verifyBudgetPendingWork(McpClient $client, string $uid): void {
    $workspace = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Pending work fixture', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspace];
    $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Pending work expenses', 'type' => 'expense'])['category']['id'];
    $payee = writeTool($client, 'budgetcheck_create_counterparty', $scope + ['name' => 'Pending work supplier'])['payee']['id'];
    $date = '2028-07-14';
    $document = writeTool($client, 'budgetcheck_create_economic_document', $scope + [
        'direction' => 'expense', 'counterpartyPayeeId' => $payee, 'payerId' => $uid, 'issueDate' => $date,
        'requestKey' => 'pending-work-document', 'reference' => 'FIXTURE-PENDING-EVIDENCE',
        'lines' => [['description' => 'Synthetic open document', 'baseMinor' => 4573, 'taxMinor' => 0]],
    ])['document'];
    writeTool($client, 'budgetcheck_record_economic_document_payment', $scope + [
        'documentId' => $document['id'], 'amountMinor' => 1000, 'payerId' => $uid,
        'requestKey' => 'pending-work-document-partial',
    ]);
    $issued = writeTool($client, 'budgetcheck_create_economic_document', $scope + [
        'direction' => 'income', 'counterpartyPayeeId' => $payee, 'collectorPayeeId' => $payee,
        'issueDate' => $date, 'dueDate' => $date,
        'requestKey' => 'pending-work-issued', 'reference' => 'FIXTURE-ISSUED-DUE',
        'lines' => [['description' => 'Synthetic open receivable', 'baseMinor' => 2000, 'taxMinor' => 0]],
    ])['document'];
    $booked = writeTool($client, 'budgetcheck_create_transaction', $scope + [
        'bookingDate' => $date, 'categoryId' => $category, 'direction' => 'expense', 'amountMinor' => 2600, 'title' => 'Booked fixture',
    ])['transactionId'];
    $source = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('pending-work-original.txt', 'Synthetic receipt');
    writeTool($client, 'budgetcheck_attach_transaction_receipt', $scope + ['transactionId' => $booked, 'fileId' => $source->getId()]);
    $plan = static fn (?int $price): array => [
        'knownAnnualPriceMinor' => $price, 'months' => array_map(static fn (int $m): array => [
            'month' => $m, 'plannedMinor' => $price, 'reserveMinor' => 100,
        ], range(1, 12)),
    ];
    $pending = writeTool($client, 'budgetcheck_create_annual_plan', $scope + [
        'title' => 'Unknown annual fixture', 'calendarYear' => 2028, 'categoryId' => $category, 'payerId' => $uid,
        'requestKey' => 'unknown-price-plan', 'revision' => $plan(null),
    ])['plan'];
    writeTool($client, 'budgetcheck_create_annual_plan', $scope + [
        'title' => 'Known zero annual fixture', 'calendarYear' => 2028, 'categoryId' => $category, 'payerId' => $uid,
        'requestKey' => 'known-zero-price-plan', 'revision' => $plan(0),
    ]);
    $filters = $scope + ['throughDate' => $date, 'transactionFrom' => $date, 'transactionTo' => $date, 'annualPlanCalendarYear' => 2028];
    $report = readTool($client, 'budgetcheck_read_pending_work', $filters + ['format' => 'csv', 'documentsLimit' => 1]);
    check(str_contains($report['csv'], 'FIXTURE-PENDING-EVIDENCE') && str_contains($report['csv'], '4573,EUR')
        && str_contains($report['csv'], 'annualPlansWithUnknownPrice') && !str_contains($report['csv'], 'Known zero annual fixture'),
        'CSV did not reuse the same authorized source scope and exact currency.');
    $parts = $report['sources'];
    $expenses = $parts['economicDocumentsWithoutVisibleExpenseAllocation']['items'];
    $outstanding = $parts['economicDocumentsWithOutstandingAmount'];
    $transactions = $parts['transactionFollowup']['items'];
    $annual = $parts['annualPlansWithUnknownPrice']['items'];
    check($report['totalsComplete'] === false && ($report['asOf']['generatedAtUtc'] ?? null) !== null
        && $expenses[0]['source']['id'] === $document['id'] && $expenses[0]['amountMinor'] === 4573
        && $expenses[0]['currencyCode'] === 'EUR' && $expenses[0]['dueDate'] === null
        && $outstanding['nextAfterId'] === $document['id']
        && $outstanding['items'][0]['outstandingMinor'] === 3573
        && $outstanding['items'][0]['reason'] === 'documentary_payment_pending'
        && $outstanding['items'][0]['dueDate'] === null && $outstanding['items'][0]['responsibleId'] === $uid
        && str_contains($report['csv'], '3573,EUR') && !str_contains($report['csv'], 'FIXTURE-ISSUED-DUE')
        && $transactions[0]['source']['id'] === $booked && $transactions[0]['ledgerState'] === 'booked'
        && $transactions[0]['receiptVisibility'] === 'present_visible'
        && array_column(array_column($annual, 'source'), 'id') === [$pending['id']],
        'The pending report mixed total coverage, currencies, missing dates, receipts or zero/unknown annual prices.');
    $next = readTool($client, 'budgetcheck_read_pending_work', $filters + [
        'documentsAfterId' => $outstanding['nextAfterId'], 'documentsLimit' => 1,
    ])['sources']['economicDocumentsWithOutstandingAmount'];
    check($next['items'][0]['source']['id'] === $issued['id'] && $next['items'][0]['outstandingMinor'] === 2000
        && $next['items'][0]['dueDate'] === $date && $next['items'][0]['reason'] === 'documentary_collection_pending',
        'The next document page lost the receivable identity, amount or due date.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'files', 'read', false);
    $noFiles = readTool($client, 'budgetcheck_read_pending_work', $filters)['sources']['transactionFollowup'];
    check($noFiles['filesPermission'] === 'not_authorized' && $noFiles['items'][0]['visibleReceiptCount'] === null,
        'The pending work report disclosed attachment visibility after the grant was revoked.');
    $policy->setGrant($uid, 'files', 'read', true);
    echo "BudgetCheck pending report retained unknown dates and price, visible original receipts, explicit grant loss and independent coverage.\n";
}

$uid = 'audit-admin';
$policy = Server::get(GrantPolicy::class);
$test = $argv[2] ?? '';
$mode = $argv[1] ?? '';
if ($mode === 'seed' || $mode === 'settings' || $mode === 'recurring-history' || $mode === 'seed-history-upgrade' || $mode === 'verify-history-upgrade' || $mode === 'verify-ui-amount-revision' || $mode === 'expense-splits' || $mode === 'verify-ui-split' || $mode === 'treasury' || $mode === 'verify-ui-treasury' || $mode === 'statements' || $mode === 'verify-ui-statement' || $mode === 'economic-documents' || $mode === 'verify-ui-economic-document' || $mode === 'annual-plans' || $mode === 'verify-ui-annual-plan' || $mode === 'customer-terms' || $mode === 'verify-ui-customer-terms' || $mode === 'project-details' || $mode === 'verify-ui-project-details' || $mode === 'contract-draft' || $mode === 'verify-ui-contract-draft' || $mode === 'project-links' || $mode === 'verify-ui-project-links'
    || in_array($mode, ['inventory-cycle-count', 'verify-ui-inventory-cycle', 'inventory-asset', 'verify-ui-inventory-asset', 'inventory-operations', 'budget-pending-work', 'scoped-pending', 'budget-month-close', 'contract-renewal-task', 'budget-payment-void',
        'customer-proposals', 'verify-ui-customer-proposals', 'inventory-tracking', 'project-onboarding', 'contract-economic-link',
        'budget-atomic-intake', 'budget-statement-chain', 'seed-statement-chain', 'verify-ui-statement-chain',
        'project-price-report', 'customer-project-link', 'inventory-asset-files', 'seed-asset-files', 'verify-ui-asset-files', 'budget-cash-commitments', 'seed-cash-browser', 'verify-ui-cash-browser', 'procurement-link', 'project-billing-batch', 'accepted-proposal-project',
        'seed-ui-debt', 'verify-ui-debt', 'verify-upgrade-project', 'commercial-dossier', 'commercial-dossier-base', 'seed-procurement-browser', 'verify-procurement-browser', 'project-profitability', 'project-margin-review', 'transaction-import', 'specialist-maintenance', 'specialist-defect', 'specialist-expense', 'specialist-expense-104', 'specialist-reimbursement', 'workspace-integrity', 'seed-dossier-upgrade', 'verify-dossier-upgrade', 'invoice-workflow', 'contract-workflow', 'business-audit', 'commercial-dossier-audit', 'seed-dossier-browser', 'verify-dossier-browser'], true)) {
    $policy->setGlobalEnabled(true);
    $policy->setEligible($uid, true);
    $policy->setGrant($uid, 'files', 'read', true);
    $modules = match ($mode) {
        'invoice-workflow' => ['budgetcheck', 'files'],
        'scoped-pending' => ['customercheck', 'projectcheck', 'budgetcheck'],
        'specialist-maintenance' => ['inventorycheck', 'maintenancecheck'],
        'specialist-defect' => ['defectcheck', 'ticketcheck'],
        'specialist-expense' => ['expensecheck', 'projectcheck'],
        'specialist-expense-104' => ['expensecheck', 'projectcheck', 'budgetcheck'],
        'specialist-reimbursement' => ['budgetcheck', 'expensecheck'],
        'project-links', 'verify-ui-project-links', 'project-profitability', 'project-margin-review' => ['budgetcheck', 'projectcheck'],
        'contract-economic-link' => ['contractcheck', 'budgetcheck'],
        'customer-project-link', 'accepted-proposal-project' => ['customercheck', 'projectcheck'],
        'commercial-dossier', 'commercial-dossier-audit', 'seed-dossier-browser', 'verify-dossier-browser' => ['customercheck', 'projectcheck', 'contractcheck'],
        'procurement-link', 'seed-procurement-browser', 'verify-procurement-browser' => ['budgetcheck', 'inventorycheck'],
        default => [$test],
    };
    if ($mode === 'contract-economic-link') {
        $policy->setGrant($uid, 'budgetcheck', 'read', true);
    }
    if (in_array($mode, ['procurement-link', 'seed-procurement-browser', 'verify-procurement-browser'], true)) {
        $policy->setGrant($uid, 'inventorycheck', 'read', true);
    }
    if (in_array($mode, ['scoped-pending', 'customer-project-link', 'accepted-proposal-project', 'commercial-dossier', 'commercial-dossier-audit', 'seed-dossier-browser', 'verify-dossier-browser'], true)) {
        $policy->setGrant($uid, 'projectcheck', 'link_customer', true);
    }
    if (in_array($mode, ['budget-atomic-intake', 'invoice-workflow'], true)) {
        $policy->setGrant($uid, 'budgetcheck', 'edit', true);
    }
    if ($mode === 'invoice-workflow') {
        $policy->setGrant($uid, 'files', 'create', true);
    }
    if ($mode === 'transaction-import') {
        $policy->setGrant($uid, 'budgetcheck', 'edit', true);
    }
    if (in_array($mode, ['specialist-reimbursement', 'specialist-expense-104'], true)) {
        $policy->setGrant($uid, 'expensecheck', 'read', true);
    }
    if ($mode === 'specialist-expense-104') {
        $policy->setGrant($uid, 'budgetcheck', 'read', true);
        $policy->setGrant($uid, 'budgetcheck', 'edit', true);
    }
    if ($mode === 'specialist-maintenance') {
        Server::get(\OCP\IConfig::class)->setAppValue('inventorycheck', 'maint_flange_enabled', '1');
        $policy->setGrant($uid, 'maintenancecheck', 'read', true);
    }
    if ($mode === 'specialist-defect') {
        $actor = Server::get(\OCP\IUserManager::class)->get($uid);
        check($actor !== null, 'The fixture admin is unavailable.');
        Server::get(\OCP\IUserSession::class)->setUser($actor);
        $policy->setGrant($uid, 'ticketcheck', 'create', true);
        $policy->setGrant($uid, 'ticketcheck', 'read', true);
    }
    if (in_array($mode, ['commercial-dossier', 'commercial-dossier-audit', 'seed-dossier-browser', 'verify-dossier-browser'], true)) {
        $policy->setGrant($uid, 'contractcheck', 'read', true);
        $policy->setGrant($uid, 'contractcheck', 'edit', true);
    }
    if (count($modules) > 1 && in_array('projectcheck', $modules, true)) {
        $policy->setGrant($uid, 'projectcheck', 'read', true);
        $policy->setGrant($uid, 'projectcheck', 'edit', true);
    }
    $tools = array_filter(Server::get(ToolRegistry::class)->administrableDefinitions(),
        static fn (array $def): bool => in_array($def['module'], $modules, true));
    $mapper = Server::get(ToolGrantsMapper::class);
    Server::get(PolicyTransaction::class)->runInternal([$uid], static fn () => null, static function () use ($uid, $tools, $mapper): bool {
        foreach ($tools as $definition) {
            $mapper->set('user', $uid, $definition['name'], 'allow');
        }
        return true;
    });
    if (in_array($mode, ['contract-renewal-task', 'contract-workflow'], true)) {
        $policy->setGrant($uid, 'tasks', 'read', true);
        $policy->setGrant($uid, 'tasks', 'create', true);
        $policy->setGrant($uid, 'tasks', 'edit', true);
    }
    $policy->setConnected($uid, true);
    $client = new McpClient(LoginFactory::basic($uid));
    if (in_array($mode, ['contract-renewal-task', 'budget-month-close'], true)) {
        $requiredTool = $mode === 'contract-renewal-task' ? 'contractcheck_upsert_renewal_task' : 'budgetcheck_manage_monthly_close';
        $capability = readTool($client, 'mcp_status')['check'][$test][$requiredTool] ?? [];
        check(in_array($capability['state'] ?? '', ['available', 'connection_selection_required'], true),
            $requiredTool . ' availability: ' . json_encode($capability, JSON_THROW_ON_ERROR));
        if ($capability['state'] === 'connection_selection_required') {
            $selections = Server::get(\OCA\Mcp\OAuth\ConnectionToolsStore::class);
            $profile = \OCA\Mcp\OAuth\ConnectionToolsStore::BASIC_PROFILE;
            $basic = $selections->get($uid, $profile);
            check($basic !== null, 'The fixture Basic connection was absent.');
            $selections->save($uid, $profile, [...$basic['tools'], $requiredTool], $basic['revision'], $basic['variants']);
        }
    }
    if ($mode === 'settings') {
        check($test === 'budgetcheck', 'The settings fixture is for BudgetCheck.');
        verifyBudgetSettings($client);
    } elseif ($mode === 'seed-history-upgrade') {
        check($test === 'budgetcheck', 'The migration rehearsal is for BudgetCheck.');
        $workspace = writeTool($client, 'budgetcheck_create_workspace', [
            'name' => 'Legacy occurrence rehearsal', 'type' => 'household', 'currencyCode' => 'EUR',
        ])['workspace']['id'];
        $scope = ['workspaceId' => $workspace];
        $category = writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Legacy rehearsal category', 'type' => 'income'])['category']['id'];
        $rule = writeTool($client, 'budgetcheck_create_recurring_income', $scope + [
            'categoryId' => $category, 'title' => 'Legacy test amount', 'amountMinor' => 4173,
            'frequency' => 'monthly', 'startDate' => '2028-01-31', 'postingMode' => 'plan',
        ])['rule']['id'];
        writeTool($client, 'budgetcheck_materialize_recurring_occurrences', $scope + ['ruleId' => $rule, 'through' => '2028-01-31']);
        $transaction = readTool($client, 'budgetcheck_list_transactions', $scope + [
            'from' => '2028-01-31', 'to' => '2028-01-31', 'categoryId' => $category,
        ])['transactions'][0]['id'];
        echo json_encode($scope + ['ruleId' => $rule, 'transactionId' => $transaction], JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-history-upgrade') {
        $name = 'budgetcheck_read_recurring_occurrence_history';
        $status = readTool($client, 'mcp_status')['check']['budgetcheck'][$name]['state'] ?? '';
        check(in_array($status, ['available', 'connection_selection_required'], true),
            'History availability after upgrade was ' . $status);
        $selections = Server::get(\OCA\Mcp\OAuth\ConnectionToolsStore::class);
        $basic = $selections->get($uid, \OCA\Mcp\OAuth\ConnectionToolsStore::BASIC_PROFILE);
        check($basic !== null, 'The fixture Basic connection was absent.');
        $selections->save($uid, \OCA\Mcp\OAuth\ConnectionToolsStore::BASIC_PROFILE,
            [...$basic['tools'], $name], $basic['revision'], $basic['variants']);
        $scope = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $history = readTool($client, 'budgetcheck_read_recurring_occurrence_history', [
            'workspaceId' => $scope['workspaceId'], 'ruleId' => $scope['ruleId'],
        ]);
        check(count($history['items']) === 1, 'The upgrade duplicated or lost the linked occurrence.');
        $row = $history['items'][0];
        check($row['outcome'] === 'legacy_transaction' && $row['transactionId'] === $scope['transactionId']
            && $row['amountMinor'] === 4173 && $row['currencyCode'] === null && $row['postingMode'] === null,
            'Migration changed the legacy identity, lost its current amount or inferred historical values.');
        echo "BudgetCheck upgrade preserved the existing recurrence and transaction identity without fabricating historical evidence.\n";
    } elseif ($mode === 'verify-upgrade-project') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $project = readTool($client, 'projectcheck_read_project', ['projectId' => $fixture['id']])['project'];
        check($project['id'] === $fixture['id'] && $project['customer']['id'] === $fixture['customerId']
            && $project['name'] === 'Fixture delivery' && $project['description'] === 'Fixture project summary',
            'ProjectCheck did not preserve the synthetic project through the BudgetCheck upgrade.');
        echo "ProjectCheck returned the original project and customer IDs after the BudgetCheck upgrade.\n";
    } elseif ($mode === 'seed-ui-debt') {
        $participant = Server::get(\OCP\IUserManager::class)->get('fixture-party');
        check($participant !== null, 'The fixture participant is missing.');
        $participant->setDisplayName('Fixture Participant');
        $workspace = writeTool($client, 'budgetcheck_create_workspace', [
            'name' => 'Debt browser after upgrade', 'type' => 'household', 'timezone' => 'Europe/Madrid', 'currencyCode' => 'EUR',
        ])['workspace']['id'];
        writeTool($client, 'budgetcheck_add_workspace_member', ['workspaceId' => $workspace, 'userId' => 'fixture-party', 'role' => 'viewer']);
        echo $workspace . PHP_EOL;
    } elseif ($mode === 'verify-ui-debt') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $detail = readTool($client, 'budgetcheck_read_internal_debt', ['workspaceId' => $fixture['workspaceId'], 'debtId' => $fixture['debtId']]);
        check($detail['debt']['id'] === $fixture['debtId'] && $detail['debt']['outstandingMinor'] === 155558
            && count($detail['settlements']) === 1 && $detail['settlements'][0]['type'] === 'expense_compensation',
            'MCP did not read the identical browser-created debt and compensation.');
        echo "BudgetCheck returned the exact browser-created debt and compensation through MCP after the upgrade.\n";
    } elseif ($mode === 'verify-ui-amount-revision') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $items = readTool($client, 'budgetcheck_read_recurring_amount_revisions',
            ['workspaceId' => $fixture['workspace'], 'ruleId' => $fixture['id']])['items'];
        $revisions = array_column($items, null, 'id');
        check($revisions[$fixture['uiAmountRevisionId']]['effectiveDate'] === '2028-06-30'
            && $revisions[$fixture['uiAmountRevisionId']]['amountMinor'] === 42500,
            'MCP did not read the revision created through the browser.');
        echo "Effective amount and native identity agree in the browser, API and MCP.\n";
    } elseif ($mode === 'expense-splits') {
        echo json_encode(verifyExpenseSplits($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'treasury') {
        echo json_encode(verifyTreasury($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'statements') {
        echo json_encode(verifyStatements($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'economic-documents') {
        echo json_encode(verifyEconomicDocuments($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'budget-payment-void') {
        verifyBudgetPaymentVoid($client, $uid);
    } elseif ($mode === 'budget-statement-chain') {
        verifyStatementChain($client, $uid);
    } elseif ($mode === 'seed-statement-chain') {
        echo json_encode(verifyStatementChain($client, $uid, true), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-statement-chain') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspace']];
        $account = readTool($client, 'budgetcheck_read_treasury_account', $scope + ['accountId' => $fixture['id']])['account'];
        check($account['reconciliation']['status'] === 'reconciled' && $account['reconciliation']['reconciledBalanceMinor'] === 11500
            && $account['reconciliation']['priorImportId'] === $fixture['priorImportId']
            && $account['reconciliation']['importId'] === $fixture['currentImportId'],
            'MCP did not read the interval and balances confirmed in the native browser.');
        $same = writeTool($client, 'budgetcheck_link_consecutive_statements', $scope + [
            'priorImportId' => $fixture['priorImportId'], 'currentImportId' => $fixture['currentImportId'],
        ], true);
        check($same['chainId'] === $fixture['chainId'], 'MCP did not recover the browser link identity.');
        echo "BudgetCheck browser and MCP reconciled the exact same consecutive statement pair.\n";
    } elseif ($mode === 'budget-atomic-intake') {
        verifyAtomicDocumentIntake($client, $uid);
    } elseif ($mode === 'customer-proposals') {
        echo json_encode(verifyCustomerProposals($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-customer-proposals') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $detail = readTool($client, 'customercheck_read_commercial_proposal', [
            'workspaceId' => $fixture['workspace'], 'companyId' => $fixture['id'], 'proposalId' => $fixture['proposalId'],
        ]);
        check($detail['versions'][0]['acceptance']['versionId'] === $fixture['acceptedId']
            && $detail['current']['acceptance'] === null && $detail['current']['amountMinor'] === 0,
            'Native UI and MCP did not agree on the exact accepted historic proposal.');
        echo "CustomerCheck kept exact monthly pricing, explicit no-charge and unknown values, immutable paged versions and one scoped acceptance.\n";
    } elseif ($mode === 'customer-terms') {
        echo json_encode(verifyCustomerTerms($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-customer-terms') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $read = readTool($client, 'customercheck_read_commercial_terms', ['workspaceId' => $fixture['workspace'], 'companyId' => $fixture['id']]);
        check($read['current']['id'] === $fixture['uiRevisionId'] && $read['current']['amountCents'] === 35123
            && $read['current']['billingCadence'] === 'monthly' && $read['history']['items'][1]['amountCents'] === 35000,
            'The native browser did not share the commercial revision identity and exact amount with MCP.');
        echo "CustomerCheck monthly EUR terms, dated certainty, history, archive/restore and browser revision verified.\n";
    } elseif ($mode === 'project-details') {
        echo json_encode(verifyProjectDetails($client), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-project-details') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $price = readTool($client, 'projectcheck_read_project', ['projectId' => $fixture['id']])['project']['commercialPrice'];
        check($price === ['status' => 'free', 'type' => null, 'amount' => null, 'currency' => null],
            'The native browser’s explicit free terms did not return through MCP.');
        echo "ProjectCheck commercial price, independent internal budget, customerless internal project, hours and browser edit verified.\n";
    } elseif ($mode === 'budget-month-close') {
        verifyBudgetMonthClose($client);
    } elseif ($mode === 'contract-renewal-task') {
        verifyContractRenewalTask($client, $uid);
    } elseif ($mode === 'project-billing-batch') {
        verifyProjectBillingBatch($client);
    } elseif ($mode === 'commercial-dossier' || $mode === 'commercial-dossier-base') {
        verifyCommercialDossier($client, $uid, $mode === 'commercial-dossier-base');
    } elseif ($mode === 'accepted-proposal-project') {
        verifyAcceptedProposalProject($client, $uid);
    } elseif ($mode === 'procurement-link') {
        verifyProcurementReceiptLink($client, $uid);
    } elseif ($mode === 'project-price-report') {
        verifyProjectPricingReport($client);
    } elseif ($mode === 'customer-project-link') {
        verifyCrmCustomerLink($client, $uid);
    } elseif ($mode === 'seed-asset-files') {
        $fixture = seedInventoryAsset($client);
        $file = Server::get(IRootFolder::class)->getUserFolder($uid)->newFile('browser-asset-warranty.txt', 'Synthetic asset original from Files');
        echo json_encode($fixture + ['fileId' => $file->getId()], JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-asset-files') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $link = readTool($client, 'inventorycheck_read_asset_file', ['assetKey' => $fixture['key'], 'fileLinkId' => $fixture['fileLinkId']])['fileLink'];
        $original = Server::get(IRootFolder::class)->getUserFolder($uid)->getById($fixture['fileId'])[0];
        check($link['id'] === $fixture['fileLinkId'] && $link['fileId'] === $fixture['fileId'] && $link['role'] === 'warranty'
            && $link['state'] === 'detached' && $original->getContent() === 'Synthetic asset original from Files',
            'InventoryCheck and MCP disagree about the file linked and detached through the browser.');
        echo "InventoryCheck browser and MCP used the same Files original without changing its bytes.\n";
    } elseif ($mode === 'seed-cash-browser') {
        echo json_encode(seedCashBrowser($client), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-cash-browser') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['id']];
        $resolved = readTool($client, 'budgetcheck_read_cash_commitment', $scope + ['commitmentId' => $fixture['resolvedId']]);
        $cancelled = readTool($client, 'budgetcheck_read_cash_commitment', $scope + ['commitmentId' => $fixture['cancelledId']]);
        $cash = readTool($client, 'budgetcheck_read_treasury_cash_outlook', $scope);
        check($resolved['commitment']['state'] === 'resolved' && $resolved['commitment']['resolvedEventId'] === $fixture['eventId']
            && $resolved['commitment']['expectedDate'] === $fixture['expectedDate'] && $resolved['commitment']['resolvedEventDate'] === $fixture['today']
            && $cancelled['commitment']['state'] === 'cancelled' && $cancelled['commitment']['cancellationReason'] === 'Synthetic correction from Treasury'
            && $cash['recordedCashByCurrency'][0]['recordedBalanceMinor'] === 11300 && $cash['items'] === [],
            'The native cash browser and MCP disagree about the commitment history or settled cash.');
        echo "BudgetCheck browser and MCP preserved exact cash expectation, resolution and cancellation IDs.\n";
    } elseif ($mode === 'budget-cash-commitments') {
        verifyCashCommitmentOutlook($client);
    } elseif ($mode === 'inventory-asset-files') {
        verifyInventoryAssetFiles($client, $uid);
    } elseif ($mode === 'project-onboarding') {
        verifyProjectOnboarding($client);
    } elseif ($mode === 'inventory-tracking') {
        verifyInventoryTracking($client, $uid);
    } elseif ($mode === 'inventory-operations') {
        verifyInventoryOperations($client, $uid);
    } elseif ($mode === 'budget-pending-work') {
        verifyBudgetPendingWork($client, $uid);
    } elseif ($mode === 'inventory-cycle-count') {
        echo json_encode(verifyInventoryCycleCount($client), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-inventory-cycle') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $args = ['campaignId' => $fixture['id']];
        $campaign = readTool($client, 'inventorycheck_read_cycle_count', $args);
        $lines = array_column($campaign['lines'], null, 'id');
        check((float)$lines[$fixture['lineId']]['qtyCounted'] === 6.0, 'The browser count did not reach MCP.');
        $stale = $client->tool('inventorycheck_close_cycle_count', $fixture['staleApproval']);
        check(($stale->structured()['operation']['state'] ?? null) !== 'succeeded', 'An outdated count was posted.');
        $close = writeTool($client, 'inventorycheck_close_cycle_count', $args, true)['campaign'];
        $scope = ['locationId' => $fixture['location'], 'itemId' => $fixture['stockItem']];
        $balances = readTool($client, 'inventorycheck_list_balances', $scope)['items'];
        $movements = readTool($client, 'inventorycheck_list_movement_history', $scope)['items'];
        check($close['status'] === 'closed' && count($close['postedMovementIds']) === 1
            && count($movements) === 2 && (float)$balances[0]['qty'] === 6.0,
            'Cycle count failed to post the exact adjustment once.');
        echo "InventoryCheck physical count changed 7 to 6, rejected stale close, retained movement identity and excluded tracked stock.\n";
    } elseif ($mode === 'inventory-asset') {
        echo json_encode(seedInventoryAsset($client), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-inventory-asset') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $args = ['assetKey' => $fixture['key']];
        $current = readTool($client, 'inventorycheck_read_asset', $args + ['historyLimit' => 1]);
        $browserLoan = $fixture['uiLoanId'] ?? null;
        $lastEvent = $browserLoan === null ? 'details_updated' : 'asset_loan_returned';
        check($current['asset']['name'] === 'Edited through InventoryCheck' && $current['asset']['revision'] === $fixture['uiRevision']
            && $current['history']['items'][0]['eventType'] === $lastEvent,
            'Browser asset edit did not return through MCP.');
        $old = readTool($client, 'inventorycheck_read_asset', $args + ['historyLimit' => 3, 'beforeId' => $current['history']['nextBeforeId']]);
        check($old['history']['items'][array_key_last($old['history']['items'])]['eventType'] === 'created',
            'Asset history lost its creation event.');
        if ($browserLoan !== null) {
            $nativeLoan = readTool($client, 'inventorycheck_read_asset_loan', ['loanId' => $browserLoan]);
            check($nativeLoan['asset']['id'] === $fixture['id'] && $nativeLoan['loan']['state'] === 'returned'
                && $nativeLoan['asset']['custody']['kind'] === 'unassigned'
                && in_array('asset_loan_started', array_column($old['history']['items'], 'eventType'), true),
                'MCP and the browser lost the same native loan or prior custody history.');
        }
        $stale = $client->tool('inventorycheck_manage_asset', $fixture['staleApproval']);
        check(($stale->structured()['operation']['state'] ?? null) !== 'succeeded', 'MCP accepted a stale asset revision.');
        $custody = writeTool($client, 'inventorycheck_manage_asset', $args + [
            'action' => 'updateCustody', 'expectedRevision' => $fixture['uiRevision'],
            'custody' => ['kind' => 'company', 'companyName' => 'Rehearsal custodian', 'locationId' => $fixture['location']],
        ], true)['record'];
        if ($browserLoan !== null) {
            $loanArgs = $args + ['expectedRevision' => $custody['revision'],
                'borrower' => ['kind' => 'company', 'companyName' => 'MCP borrowing company'], 'dueOn' => '2028-09-10'];
            $loan = writeTool($client, 'inventorycheck_loan_asset', $loanArgs, true);
            check($loan['asset']['custody']['companyName'] === 'MCP borrowing company'
                && $loan['asset']['owners'] === $custody['owners'] && $loan['stockMovementCreated'] === false
                && !$client->tool('inventorycheck_loan_asset', ['expectedRevision' => $loan['asset']['revision']] + $loanArgs)->ok(),
                'The loan changed ownership, created a stock movement or permitted a second open loan.');
            $returned = writeTool($client, 'inventorycheck_return_asset_loan', $args + [
                'loanId' => $loan['loan']['id'], 'expectedRevision' => $loan['asset']['revision'],
            ], true);
            check($returned['loan']['id'] === $loan['loan']['id'] && $returned['loan']['state'] === 'returned'
                && $returned['asset']['custody'] === $custody['custody'] && $returned['stockMovementCreated'] === false,
                'Returning the asset lost the loan ID or the exact prior custodian.');
            $custody['revision'] = $returned['asset']['revision'];
            echo "InventoryCheck verified browser and MCP asset loan/return, protected owner shares and restored separate custody.\n";
        }
        $retired = writeTool($client, 'inventorycheck_manage_asset', $args + [
            'action' => 'changeStatus', 'expectedRevision' => $custody['revision'], 'status' => 'retired',
        ], true)['record'];
        $shares = array_column($retired['owners'], 'shareBps', 'companyName');
        $stock = readTool($client, 'inventorycheck_list_balances', ['locationId' => $fixture['location']]);
        check($retired['id'] === $fixture['id'] && $retired['status'] === 'retired' && $retired['ownerRevision'] === 1
            && $retired['custody']['companyName'] === 'Rehearsal custodian'
            && $shares['Rehearsal company A'] === 6000 && $shares['Rehearsal company B'] === 4000
            && $stock['items'] === [], 'Asset ownership, custody, retirement or separation from stock failed.');
        echo "InventoryCheck verified exact 60/40 ownership, separate custody, native browser edit, audit cursor, safe replay and retirement with no stock movement.\n";
    } elseif ($mode === 'seed-procurement-browser') {
        echo json_encode(verifyProcurementReceiptLink($client, $uid, true), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-procurement-browser') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspace'], 'documentId' => $fixture['id']];
        $link = readTool($client, 'budgetcheck_list_procurement_receipt_links', $scope)['items'][0];
        $doc = readTool($client, 'budgetcheck_read_economic_document', $scope)['document'];
        $order = readTool($client, 'inventorycheck_read_order_sheet', ['orderSheetId' => $fixture['orderSheetId']]);
        check($link['id'] === $fixture['linkId'] && $link['state'] === 'detached' && $link['movementId'] === $fixture['movementId']
            && $doc['expenseReferences'][0]['id'] === $fixture['allocationId'] && $order['sheet']['status'] === 'received',
            'Native detach changed the invoice allocation or order receipt identity.');
        echo "Native BudgetCheck receipt panel loaded the exact MCP relation and its detach was read back through MCP.\n";
    } elseif ($mode === 'invoice-workflow' || $mode === 'contract-workflow') {
        require_once __DIR__ . '/composed-fixture.php';
        if ($mode === 'invoice-workflow') {
            verifyInvoiceWorkflow($client, $uid);
        } else {
            verifyReminderWorkflow($client, $uid);
        }
    } elseif ($mode === 'workspace-integrity') {
        verifyWorkspaceIntegrity($client, $uid);
    } elseif ($mode === 'business-audit') {
        verifyBudgetPaymentVoid($client, $uid, true);
    } elseif ($mode === 'seed-dossier-upgrade') {
        echo json_encode(verifyCommercialDossier($client, $uid, true, false, true), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-dossier-upgrade') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspaceId'], 'companyId' => $fixture['companyId']];
        $dossier = readTool($client, 'customercheck_read_commercial_dossier', $scope)['sections'];
        $proposal = readTool($client, 'customercheck_read_commercial_proposal', $scope + ['proposalId' => $fixture['proposalId']]);
        check($dossier['opportunities']['items'][0]['id'] === $fixture['dealId']
            && $dossier['activities']['items'][0]['id'] === $fixture['activityId']
            && $dossier['proposals']['items'][0]['id'] === $fixture['proposalId']
            && $dossier['opportunityLinks'] === ['status' => 'available', 'items' => [], 'nextBeforeId' => null, 'hasMore' => false]
            && $proposal['current']['acceptance']['id'] === $fixture['acceptanceId'],
            'The native upgrade lost a prior company record, proposal acceptance or new relationship schema.');
        echo "CustomerCheck upgrade preserved the original opportunity, activity and accepted proposal IDs; the new relationship schema is available.\n";
    } elseif ($mode === 'seed-dossier-browser') {
        echo json_encode(verifyCommercialDossier($client, $uid, false, false, true), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-dossier-browser') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspaceId'], 'companyId' => $fixture['companyId']];
        $dossier = readTool($client, 'customercheck_read_commercial_dossier', $scope)['sections'];
        $history = readTool($client, 'customercheck_read_dossier_link_history',
            $scope + ['kind' => 'contract', 'linkId' => $fixture['contractLinkId']]);
        $reattached = readTool($client, 'customercheck_read_dossier_link_history',
            $scope + ['kind' => 'contract', 'linkId' => $fixture['reattachedLinkId']]);
        check($dossier['contracts']['items'] === [] && $dossier['projects']['items'][0]['projectId'] === $fixture['projectId']
            && $history['state'] === 'detached' && $history['events'][1]['reason'] === 'Synthetic browser dossier correction'
            && $reattached['state'] === 'detached' && $reattached['contractId'] === $history['contractId']
            && $reattached['acceptedRevision'] === $history['acceptedRevision']
            && readTool($client, 'contractcheck_read_contract', ['id' => $fixture['contractId']])['contract']['id'] === $fixture['contractId'],
            'MCP did not see the native dossier correction or its original records.');
        echo "Native CustomerCheck dossier opened exact MCP links and its reviewed correction was read back through MCP.\n";
    } elseif ($mode === 'commercial-dossier-audit') {
        verifyCommercialDossier($client, $uid, false, true);
    } elseif ($mode === 'scoped-pending') {
        verifyScopedPendingWork($client, $uid);
    } elseif ($mode === 'transaction-import') {
        verifyTransactionImport($client, $uid);
    } elseif ($mode === 'specialist-maintenance') {
        verifyMaintenanceStockCross($client, $uid);
    } elseif ($mode === 'specialist-defect') {
        verifyDefectTicketCross($client, $uid);
    } elseif ($mode === 'specialist-reimbursement') {
        verifyReimbursementLink($client, $uid);
    } elseif ($mode === 'specialist-expense') {
        verifyExpenseProjectCross($client, $uid);
    } elseif ($mode === 'specialist-expense-104') {
        verifyExpense104($client, $uid);
    } elseif ($mode === 'project-margin-review') {
        verifyReviewedProjectMargin($client);
    } elseif ($mode === 'project-profitability') {
        verifyProjectProfitability($client);
    } elseif ($mode === 'project-links') {
        echo json_encode(verifyProjectWorkspaceLink($client), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-project-links') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $project = ['projectId' => $fixture['project']];
        $workspace = ['workspaceId' => $fixture['workspace']];
        $visible = readTool($client, 'budgetcheck_read_workspace_project_link', $workspace)['link'];
        check($visible['id'] === $fixture['id'] && $visible['revision'] === $fixture['uiRelinkRevision'],
            'The native browser did not reattach the same relationship ID.');
        $detached = writeTool($client, 'budgetcheck_detach_project_workspace', [
            'linkId' => $fixture['id'], 'reason' => 'MCP rehearsal detachment', 'requestKey' => 'mcp-detach-example',
        ], true)['link'];
        check($detached['id'] === $fixture['id'] && $detached['state'] === 'detached'
            && readTool($client, 'budgetcheck_read_project_workspace_link', $project)['link'] === null
            && readTool($client, 'budgetcheck_read_workspace_project_link', $workspace)['link'] === null,
            'MCP detach left a live link behind.');
        $other = writeTool($client, 'budgetcheck_link_project_workspace', $project + [
            'workspaceId' => $fixture['otherWorkspace'], 'requestKey' => 'replacement-link',
        ], true)['link'];
        $original = readTool($client, 'budgetcheck_link_project_workspace', $fixture['originalApproval']);
        check(($original['operation']['replayed'] ?? false) === true
            && $original['operation']['resource_refs']['project_workspace_link_id'] === $fixture['id']
            && $other['id'] !== $fixture['id'], 'A replacement pair broke replay of the prior relationship receipt.');
        $links = Server::get(\OCA\BudgetCheck\Service\ProjectWorkspaceLinkService::class);
        $history = $links->historyForProject($fixture['project'], $uid, 0, 2);
        $continuation = $links->historyForProject($fixture['project'], $uid, $history['nextAfterId']);
        check(array_column($history['items'], 'eventType') === ['linked', 'detached']
            && array_column($continuation['items'], 'eventType') === ['relinked', 'detached', 'linked']
            && $continuation['items'][1]['reason'] === 'MCP rehearsal detachment',
            'Paginated native relationship history lost its events or reasons.');
        echo "Project and workspace native IDs, conflict prevention, browser detach/relink, receipt replay and scoped history verified.\n";
    } elseif ($mode === 'contract-economic-link') {
        verifyContractEconomicLink($client, $uid);
    } elseif ($mode === 'contract-draft') {
        echo json_encode(verifyContractDraft($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-contract-draft') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $key = ['id' => $fixture['id']];
        $complete = readTool($client, 'contractcheck_read_contract', $key)['contract'];
        $status = readTool($client, 'mcp_status');
        if (($status['check']['contractcheck']['contractcheck_read_costs']['state'] ?? null) === 'available') {
            verifyContractCostsAndParties($client, $uid, $fixture['id']);
        }
        check($complete['revision'] === $fixture['uiRevision'] && $complete['endDate'] === '2028-07-31'
            && $complete['noticeValue'] === 30 && $complete['noticeUnit'] === 'days',
            'MCP and the browser did not agree on the completed draft.');
        $active = writeTool($client, 'contractcheck_activate_contract', $key + ['revision' => $complete['revision']], true)['contract'];
        $renewalWindow = readTool($client, 'contractcheck_list_contracts', [
            'status' => 'active', 'deadlineKind' => 'termEnd', 'deadlineFrom' => '2028-07-30', 'deadlineTo' => '2028-07-31',
        ]);
        check(array_column($renewalWindow['items'], 'id') === [$fixture['id']]
            && $renewalWindow['items'][0]['matchedDeadlineDate'] === '2028-07-31'
            && $renewalWindow['coverage']['moreSourceRows'] === false,
            'Contract interval query lost its native civil date or coverage.');
        $terminated = writeTool($client, 'contractcheck_terminate_contract', $key + [
            'revision' => $active['revision'], 'terminatedAt' => '2026-12-10',
        ], true)['contract'];
        $archived = writeTool($client, 'contractcheck_archive_contract', $key + ['revision' => $terminated['revision']], true)['contract'];
        $reopened = writeTool($client, 'contractcheck_reopen_contract', $key + ['revision' => $archived['revision']], true)['contract'];
        check($active['status'] === 'active' && $terminated['status'] === 'terminated'
            && $archived['status'] === 'archived' && $reopened['status'] === 'active'
            && $reopened['id'] === $fixture['id'] && $reopened['endDate'] === '2028-07-31',
            'ContractCheck lifecycle transitions lost native identity or the reviewed term.');
        echo "ContractCheck incomplete and indefinite drafts, lifecycle transitions, original Files retention and native browser revision verified.\n";
    } elseif ($mode === 'annual-plans') {
        echo json_encode(verifyAnnualPlans($client, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    } elseif ($mode === 'verify-ui-annual-plan') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspace'], 'planId' => $fixture['id']];
        $plan = readTool($client, 'budgetcheck_read_annual_plan', $scope)['plan'];
        $prior = readTool($client, 'budgetcheck_read_annual_plan', $scope + ['revisionId' => $fixture['priorRevisionId']])['plan'];
        check($plan['knownAnnualPriceMinor'] === 0 && $plan['revisionId'] === $fixture['uiRevisionId']
            && $plan['months'][0]['reserveMinor'] === 1300 && $prior['knownAnnualPriceMinor'] === 12001,
            'The native browser revision, known zero, reserves or original revision differs from MCP readback.');
        echo "Annual plan price, reserve, booked actual, explicit unknown/zero and native browser revision verified.\n";
    } elseif ($mode === 'verify-ui-economic-document') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspace'], 'documentId' => $fixture['id']];
        $doc = readTool($client, 'budgetcheck_read_economic_document', $scope)['document'];
        $payments = array_column($doc['payments'], null, 'id');
        $wasVoided = $fixture['uiPaymentVoided'] ?? false;
        $payment = $payments[$fixture['uiPaymentId']];
        check($doc['outstandingMinor'] === ($wasVoided ? 9400 : 9277) && $payment['amountMinor'] === 123
            && $payment['status'] === ($wasVoided ? 'voided' : 'recorded')
            && $payment['paidOn'] === null && !array_key_exists('sourceFile', $doc),
            'The MCP and browser did not agree on the exact payment, unknown date or document amount.');
        echo "Mixed document, original Files reference, payment identities and bidirectional read/write verified.\n";
    } elseif ($mode === 'verify-ui-statement') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspace']];
        $account = readTool($client, 'budgetcheck_read_treasury_account', $scope + ['accountId' => $fixture['id']])['account'];
        $import = readTool($client, 'budgetcheck_read_statement_reconciliation', $scope + ['importId' => $fixture['uiImportId']]);
        check($account['reconciliation']['reconciledBalanceMinor'] === 10223 && $import['accountId'] === $fixture['id']
            && $import['rows'][0]['reconciledEventId'] === $fixture['browserEventId'],
            'The statement and event identities or reconciled balance differ between MCP and the browser.');
        echo "Statement simulations, stable imports, partial matches, final reconciliation and bidirectional read/write verified.\n";
    } elseif ($mode === 'verify-ui-treasury') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $scope = ['workspaceId' => $fixture['workspace'], 'accountId' => $fixture['uiAccountId']];
        $account = readTool($client, 'budgetcheck_read_treasury_account', $scope)['account'];
        $events = readTool($client, 'budgetcheck_list_treasury_events', $scope)['items'];
        check($account['calculatedBalanceMinor'] === 1521 && $events[0]['id'] === $fixture['uiEventId'],
            'The MCP and browser treasury account identities or balances differ.');
        echo "Treasury advances, contributions, transfers, reimbursement, stale plans and bidirectional read/write verified.\n";
    } elseif ($mode === 'verify-ui-split') {
        $fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
        $split = readTool($client, 'budgetcheck_read_expense_split', ['workspaceId' => $fixture['workspace'], 'transactionId' => $fixture['uiTransactionId']]);
        check($split['splitId'] === $fixture['uiSplitId'] && $split['scope'] === 'personal' && $split['allocations'][0]['amountMinor'] === 1234,
            'MCP and the browser returned different identities or amounts for the new split.');
        echo "Opening balance, exact partner split, cutoff and bidirectional browser read/write verified.\n";
    } elseif ($mode === 'recurring-history') {
        check($test === 'budgetcheck', 'The recurrence history fixture is for BudgetCheck.');
        $workspace = writeTool($client, 'budgetcheck_create_workspace', [
            'name' => 'Occurrence history fixture', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
        ])['workspace']['id'];
        echo json_encode(verifyBudgetRecurring($client, $workspace), JSON_THROW_ON_ERROR) . PHP_EOL;
    } else {
        echo json_encode(seed($client, $test, $uid), JSON_THROW_ON_ERROR) . PHP_EOL;
    }
} else {
    $client = new McpClient(LoginFactory::basic($uid));
    verify($client, $test, json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR));
    echo $test . " MCP confirmed the same records and native IDs after the browser edit.\n";
}
