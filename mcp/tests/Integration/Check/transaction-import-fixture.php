<?php
/* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later */
declare(strict_types=1);

use OCA\Mcp\Tests\Integration\Support\McpClient;
use OCP\Files\IRootFolder;
use OCP\Server;

function verifyTransactionImport(McpClient $client, string $uid): void {
    $date = date('Y-m-d');
    $workspaceId = writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Transaction import rehearsal', 'type' => 'household', 'currencyCode' => 'EUR',
    ])['workspace']['id'];
    $scope = ['workspaceId' => $workspaceId];
    $category = writeTool($client, 'budgetcheck_create_category',
        $scope + ['name' => 'Import expense category', 'type' => 'expense'])['category']['id'];
    $folder = Server::get(IRootFolder::class)->getUserFolder($uid);
    $tool = 'budgetcheck_import_transactions';
    $map = static fn (array $columns): array => array_map(
        static fn (string $source, string $target): array => ['source' => $source, 'target' => $target],
        array_keys($columns), array_values($columns),
    );
    $mapping = ['type' => 'direction', 'day' => 'bookingDate', 'cents' => 'amountMinor', 'label' => 'title',
        'category' => 'categoryId', 'key' => 'externalRef'];
    $csvHeader = "type,day,cents,label,category,key\n";
    $first = "expense,$date,1250,First booked import,$category,fixture-import-first\n";
    $second = "expense,$date,2490,Second booked import,$category,fixture-import-second\n";
    $file = $folder->newFile('transaction-import.csv', $csvHeader . $first . $second);
    $args = $scope + ['mode' => 'import', 'fileId' => $file->getId(), 'format' => 'csv', 'mapping' => $map($mapping)];
    $ledger = static fn (): array => readTool($client, 'budgetcheck_list_transactions', $scope + ['from' => $date, 'to' => $date]);
    $preview = readTool($client, $tool, $args);
    check($preview['review']['ready'] && $preview['review']['counts']['ready'] === 2 && $ledger()['total'] === 0,
        'The import simulation could not validate the two rows without writing them.');
    $saved = writeTool($client, $tool, $args, true);
    $ids = array_column($saved['transactions'], 'transactionId');
    check(count($ids) === 2 && count(array_unique($ids)) === 2 && $ledger()['total'] === 2,
        'The confirmed replay did not preserve the two native transaction identities.');
    $conflict = readTool($client, $tool, $args)['review'];
    check(!$conflict['ready'] && $conflict['counts']['conflict'] === 2 && $ledger()['total'] === 2,
        'A new import failed to detect both previously booked references.');

    $invalid = $folder->newFile('transaction-import-invalid.csv', $csvHeader
        . "expense,$date,117,Third booked import,$category,fixture-import-third\n"
        . "expense,$date,117,Third booked import,$category,fixture-import-third\n"
        . "expense,$date,115,Missing category,999999,fixture-import-invalid\n");
    $invalidArgs = ['fileId' => $invalid->getId()] + $args;
    $preview = readTool($client, $tool, $invalidArgs);
    check(!$preview['review']['ready'] && $preview['review']['counts']['invalid'] === 1
        && $preview['review']['counts']['duplicate_in_file'] === 1,
        'A native category error or a duplicate source row escaped simulation.');
    $result = $client->tool($tool, $invalidArgs + [
        'confirm' => true, 'plan_state' => $preview['plan_state'], 'operation_id' => $preview['operation_id'],
    ]);
    check((!$result->ok() || ($result->structured()['operation']['state'] ?? null) !== 'succeeded')
        && $ledger()['total'] === 2, 'An invalid import wrote a partial ledger.');

    $jsonRow = ['type' => 'expense', 'day' => $date, 'cents' => 1300, 'label' => 'Third booked import',
        'category' => $category, 'key' => 'fixture-import-json'];
    $json = $folder->newFile('transaction-import.json', json_encode([$jsonRow], JSON_THROW_ON_ERROR));
    $jsonArgs = ['fileId' => $json->getId(), 'format' => 'json'] + $args;
    $preview = readTool($client, $tool, $jsonArgs);
    $jsonRow['cents'] = 1301;
    $json->putContent(json_encode([$jsonRow], JSON_THROW_ON_ERROR));
    $stale = $client->tool($tool, $jsonArgs + [
        'confirm' => true, 'plan_state' => $preview['plan_state'], 'operation_id' => $preview['operation_id'],
    ]);
    check((!$stale->ok() || ($stale->structured()['operation']['state'] ?? null) !== 'succeeded')
        && $ledger()['total'] === 2, 'Changing the source after simulation added a transaction.');
    $jsonResult = writeTool($client, $tool, $jsonArgs, true);
    check(count($jsonResult['transactions']) === 1 && $ledger()['total'] === 3,
        'The explicit JSON re-preview did not apply exactly one native transaction.');
    $correctionMapping = ['id' => 'transactionId', 'revision' => 'version', 'key' => 'externalRef', 'cents' => 'amountMinor'];
    $before = readTool($client, 'budgetcheck_read_transaction', $scope + ['transactionId' => $ids[0]])['transaction'];
    $correctionFile = $folder->newFile('transaction-correction.json', json_encode([[
        'id' => $ids[0], 'revision' => $before['version'], 'key' => 'fixture-import-first', 'cents' => 1300,
    ]], JSON_THROW_ON_ERROR));
    $correctArgs = $scope + ['mode' => 'correct', 'fileId' => $correctionFile->getId(), 'format' => 'json', 'mapping' => $map($correctionMapping)];
    $correction = readTool($client, $tool, $correctArgs)['review'];
    $diff = $correction['rows'][0]['nativePayload'];
    check($correction['ready'] && $diff['before']['amountMinor'] === 1250 && $diff['after']['amountMinor'] === 1300,
        'The correction did not expose the exact native differences before writing.');
    $corrected = writeTool($client, $tool, $correctArgs, true);
    $after = readTool($client, 'budgetcheck_read_transaction', $scope + ['transactionId' => $ids[0]])['transaction'];
    check($corrected['transactions'][0]['transactionId'] === $ids[0] && $after['amount']['minor'] === 1300
        && $after['version'] === $before['version'] + 1 && $ledger()['total'] === 3,
        'The correction did not advance exactly one existing transaction revision.');
    $oldRevision = readTool($client, $tool, $correctArgs)['review'];
    check(!$oldRevision['ready'] && $oldRevision['counts']['invalid'] === 1,
        'A new correction preview accepted an already superseded native revision.');
    $historicalRow = ['day' => '2024-01-19', 'key' => 'fixture-import-historical'] + $jsonRow;
    $historical = $folder->newFile('transaction-import-history.json', json_encode([$historicalRow], JSON_THROW_ON_ERROR));
    $historicalArgs = ['fileId' => $historical->getId()] + $jsonArgs;
    $old = writeTool($client, $tool, $historicalArgs)['transactions'][0];
    $stored = readTool($client, 'budgetcheck_read_transaction', $scope + ['transactionId' => $old['transactionId']])['transaction'];
    writeTool($client, 'budgetcheck_delete_transaction', $scope + ['transactionId' => $stored['id'], 'version' => $stored['version']]);
    $blocked = readTool($client, $tool, $historicalArgs)['review'];
    check(!$blocked['ready'] && $blocked['rows'][0]['existing'][0]['transactionId'] === $stored['id']
        && $blocked['rows'][0]['existing'][0]['isDeleted'] === true,
        'The import allowed a deleted external reference from a different period to be reused.');
    echo "Transaction import verified CSV, JSON, row and version conflicts, source changes, replays and deleted historical references.\n";
}
