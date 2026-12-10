<?php
/* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later */
declare(strict_types=1);

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Tests\Integration\Support\McpClient;
use OCP\Server;

function verifyReimbursementLink(McpClient $client, string $uid): void {
    $date = date('Y-m-d');
    $categories = Server::get(\OCA\ExpenseCheck\Service\CategoryService::class);
    $category = $categories->saveCategory(null, ['code' => 'MCP-REIMB', 'name' => 'Reimbursement fixture', 'active' => true], $uid);
    $center = $categories->saveCostCenter(null, ['code' => 'MCP-REIMB-CENTER', 'name' => 'Reimbursement fixture', 'active' => true], $uid);
    $createClaim = static function (string $title) use ($date, $category, $center) {
        $claim = Server::get(\OCA\ExpenseCheck\Service\ClaimLifecycleService::class)->createDraft('fixture-party', $title, 'EUR');
        $lines = Server::get(\OCA\ExpenseCheck\Service\ClaimLineService::class);
        foreach ([['25.00', 2500, true], ['5.00', 500, false]] as [$amount, $minor, $reimbursable]) {
            $lines->addLine($claim, [
                'line_type' => 'receipt', 'occurred_on' => $date, 'category_id' => $category->getId(),
                'amount' => $amount, 'reimbursable' => $reimbursable,
            ], [['cost_center_id' => $center->getId(), 'amount_minor' => $minor]], 'fixture-party');
        }
        // Fixture setup isolates this workflow from approval routing. The settlement below uses the native service.
        $claim->setStatus('approved');
        Server::get(\OCA\ExpenseCheck\Db\ClaimMapper::class)->update($claim);
        return $claim;
    };
    $claim = $createClaim('Synthetic settled reimbursement');
    $other = $createClaim('Second synthetic reimbursement');
    $unpaid = $createClaim('Approved claim awaiting settlement');
    $batch = Server::get(\OCA\ExpenseCheck\Service\SettlementService::class)
        ->settle([$claim->getId(), $other->getId()], 'FIXTURE-REIMBURSEMENT', $uid);

    $createWorkspace = static function (string $name, string $currency = 'EUR') use ($client): array {
        return ['workspaceId' => writeTool($client, 'budgetcheck_create_workspace', [
            'name' => $name, 'type' => 'household', 'currencyCode' => $currency,
        ])['workspace']['id']];
    };
    $scope = $createWorkspace('Reimbursement bookkeeping');
    $otherScope = $createWorkspace('Second reimbursement ledger');
    $foreignScope = $createWorkspace('Foreign currency ledger', 'USD');
    $book = static function (array $scope, int $minor, string $direction = 'expense') use ($client, $date): int {
        $category = writeTool($client, 'budgetcheck_create_category',
            $scope + ['name' => 'Reimbursement '.$minor.' '.$direction, 'type' => $direction])['category']['id'];
        return writeTool($client, 'budgetcheck_create_transaction', $scope + [
            'direction' => $direction, 'bookingDate' => $date, 'categoryId' => $category,
            'amountMinor' => $minor, 'title' => 'Existing reimbursement ledger entry',
        ])['transactionId'];
    };
    $transaction = $book($scope, 2500);
    $otherTransaction = $book($otherScope, 2500);
    $wrongAmount = $book($scope, 3000);
    $wrongDirection = $book($scope, 2500, 'income');
    $wrongCurrency = $book($foreignScope, 2500);
    $list = static fn (array $ledger): array => readTool($client, 'budgetcheck_list_transactions', $ledger + ['from' => $date, 'to' => $date]);
    $read = static fn (): array => readTool($client, 'budgetcheck_read_transaction', $scope + ['transactionId' => $transaction])['transaction'];
    $counts = [$list($scope)['total'], $list($otherScope)['total'], $list($foreignScope)['total']];
    $original = $read();
    $linkTool = 'budgetcheck_link_expense_reimbursement';
    $readTool = 'budgetcheck_read_expense_reimbursement_link';
    $target = $scope + ['transactionId' => $transaction];
    $args = $target + ['claimId' => $claim->getId()];
    $persistedClaim = Server::get(\OCA\ExpenseCheck\Db\ClaimMapper::class)->findByIdRaw($claim->getId());
    check($persistedClaim !== null && $persistedClaim->getTotalMinor() === 3000
        && $persistedClaim->getReimbursableTotalMinor() === 2500 && $persistedClaim->getNonreimbursableTotalMinor() === 500,
        'ExpenseCheck must persist an explicitly non-reimbursable line outside the settled payout.');
    $preview = readTool($client, $linkTool, $args);
    check($preview['requiresConfirmation'] === true && $preview['settlement']['amountMinor'] === 2500
        && readTool($client, $readTool, $target)['link'] === null && $read() === $original,
        'Preview did not isolate the reimbursable amount or wrote to the ledger.');
    foreach ([
        ['claimId' => $unpaid->getId()] + $target,
        ['transactionId' => $wrongAmount] + $args,
        ['transactionId' => $wrongDirection] + $args,
        $foreignScope + ['transactionId' => $wrongCurrency, 'claimId' => $claim->getId()],
    ] as $invalid) {
        check(!$client->tool($linkTool, $invalid)->ok(), 'An unpaid, mismatched or non-expense movement was accepted.');
    }
    $competing = $otherScope + ['transactionId' => $otherTransaction, 'claimId' => $claim->getId()];
    $competingPlan = readTool($client, $linkTool, $competing);
    $saved = writeTool($client, $linkTool, $args, true)['link'];
    $fresh = writeTool($client, $linkTool, $args)['link'];
    $readBack = readTool($client, $readTool, $target);
    $competingResult = $client->tool($linkTool, $competing + [
        'confirm' => true, 'plan_state' => $competingPlan['plan_state'], 'operation_id' => $competingPlan['operation_id'],
    ]);
    check($saved['id'] > 0 && $saved === $fresh && $readBack['link'] === $saved && $readBack['status'] === 'matched'
        && $saved['batchId'] === $batch->getId() && $saved['claimId'] === $claim->getId()
        && $saved['transactionId'] === $transaction && $saved['amountMinor'] === 2500,
        'The link, the repeat confirmation and the native read did not return the same identities.');
    check((!$competingResult->ok() || ($competingResult->structured()['operation']['state'] ?? null) !== 'succeeded')
        && !$client->tool($linkTool, $competing)->ok()
        && !$client->tool($linkTool, ['claimId' => $other->getId()] + $target)->ok(),
        'The original claim or movement could be applied to a second pairing.');
    check(readTool($client, $readTool, $otherScope + ['transactionId' => $otherTransaction])['link'] === null
        && $counts === [$list($scope)['total'], $list($otherScope)['total'], $list($foreignScope)['total']]
        && $read() === $original, 'Linking or retrying changed the ledger count or the original BudgetCheck movement.');
    writeTool($client, 'budgetcheck_update_transaction', $target + ['version' => $original['version'], 'amountMinor' => 2600]);
    $changed = readTool($client, $readTool, $target);
    check($changed['status'] === 'movement_changed' && $changed['link'] === $saved,
        'An amended ledger amount did not preserve the link and flag the discrepancy.');
    Server::get(GrantPolicy::class)->setGrant($uid, 'expensecheck', 'read', false);
    check(!$client->tool($readTool, $target)->ok() && !$client->tool($linkTool, $args)->ok(),
        'Reimbursement data remained accessible after the supplemental grant was removed.');
    echo "Reimbursement link preserved the original expense and count across replays, rejected competing pairings and exposed an amended ledger amount.\n";
}
