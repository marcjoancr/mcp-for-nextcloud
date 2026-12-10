<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Mcp\Tools\ToolRegistry;
use OCA\Mcp\Tests\Integration\Support\LoginFactory;
use OCA\Mcp\Tests\Integration\Support\McpClient;
use OCP\Server;

define('OC_CONSOLE', true);
chdir('/var/www/html');
require 'lib/base.php';

foreach (['mcp', 'budgetcheck'] as $app) {
    Server::get(\OCP\App\IAppManager::class)->loadApp($app);
}
foreach (['Credential', 'Http', 'LoginFactory', 'McpClient', 'ToolReply'] as $support) {
    require __DIR__ . '/check-support/' . $support . '.php';
}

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
function writeTool(McpClient $client, string $name, array $arguments, ?string $show = null, bool $replay = false): array {
    $response = $client->tool($name, $arguments);
    check($response->ok(), $name . ' preview ' . $response->describe());
    $plan = $response->structured();
    check(($plan['requiresConfirmation'] ?? false) === true, $name . ' did not ask for confirmation');
    if ($show !== null) {
        check(str_contains($response->text(), $show), $name . ' approval omits ' . $show);
    }
    $arguments += ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
    $outcome = readTool($client, $name, $arguments);
    check(($outcome['operation']['state'] ?? false) === 'succeeded', $name . ' did not report success ' . json_encode($outcome));
    if ($replay) {
        $again = readTool($client, $name, $arguments);
        check(($again['operation']['replayed'] ?? false) === true, $name . ' did not replay safely');
        check($again['operation']['resource_refs'] === $outcome['operation']['resource_refs'], $name . ' changed resource identity on replay');
    }
    return $outcome;
}
function id(array $result, string ...$keys): int {
    foreach ($keys as $key) {
        $result = $result[$key] ?? throw new RuntimeException('Response has no key ' . $key . ' ' . json_encode($result));
    }
    check(is_int($result) && $result > 0, 'Response has no positive ID');
    return $result;
}
function setupClient(string $uid, array $names): McpClient {
    $policy = Server::get(GrantPolicy::class);
    $policy->setEligible($uid, true);
    $mapper = Server::get(\OCA\Mcp\Db\ToolGrantsMapper::class);
    Server::get(\OCA\Mcp\Access\Policy\Transactions\PolicyTransaction::class)->runInternal([$uid],
        static fn () => null,
        static function () use ($uid, $names, $mapper): bool {
            foreach ($names as $name) {
                $mapper->set('user', $uid, $name, 'allow');
            }
            return true;
        });
    $policy->setConnected($uid, true);
    return new McpClient(LoginFactory::basic($uid));
}

use OCA\Mcp\Tests\Integration\Support\Credential;
use OCA\Mcp\Tests\Integration\Support\Http;
use OCP\IUserManager;
use OCP\IDBConnection;
use OCA\BudgetCheck\Service\WorkspaceService;
use OCA\BudgetCheck\Service\WorkspaceDeletionService;
use OCP\DB\QueryBuilder\IQueryBuilder;

function nativeDebt(Credential $credential, string $method, string $path, array $parameters = []): array {
    $headers = ['Authorization: ' . $credential->authorization(), 'OCS-APIRequest: true', 'Content-Type: application/json'];
    return Http::request(
        $method, Http::BASE . '/index.php/apps/budgetcheck/' . $path, $headers,
        $method === 'GET' ? null : json_encode($parameters, JSON_THROW_ON_ERROR),
    );
}

function responseData(array $response, int ...$status): array {
    check(in_array($response['status'], $status, true), 'Unexpected native debt HTTP status ' . $response['status']);
    return json_decode($response['body'], true, flags: JSON_THROW_ON_ERROR);
}

function addLegacyRow(string $table, array $fields): void {
    $query = Server::get(IDBConnection::class)->getQueryBuilder();
    $values = [];
    foreach ($fields as $key => $value) {
        $values[$key] = $query->createNamedParameter($value, is_int($value) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
    }
    $query->insert($table)->values($values)->executeStatement();
}

function migrateDebtFixture(int $workspaceId, string $manager, bool $apply): array {
    $cmd = [PHP_BINARY, 'occ', 'mcp:budgetcheck:migrate-debts', (string)$workspaceId, $manager];
    if ($apply) {
        $cmd[] = '--apply';
    }
    $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    check(is_resource($process), 'Could not start the native debt migration command');
    $json = trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    check(proc_close($process) === 0, 'Debt migration reported an error');
    return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
}

function countDebtFixtureRows(string $table, string $key, array $ids): int {
    $query = Server::get(IDBConnection::class)->getQueryBuilder();
    $cursor = $query->select($query->func()->count('*'))->from($table)
        ->where($query->expr()->in($key, $query->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))
        ->executeQuery();
    try {
        return (int)$cursor->fetchOne();
    } finally {
        $cursor->closeCursor();
    }
}

try {
    check(getenv('MCP_CHECK_DISPOSABLE') === '1', 'Run this fixture only in a disposable Nextcloud instance');
    $manager = 'audit-admin';
    $tag = bin2hex(random_bytes(5));
    $viewer = 'debt-viewer-' . $tag;
    $date = date('Y-m-d');
    check(Server::get(IUserManager::class)->createUser($viewer, bin2hex(random_bytes(24))) !== false, 'Could not create fixture viewer');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGlobalEnabled(true);
    $tools = [
        'budgetcheck_create_workspace', 'budgetcheck_add_workspace_member', 'budgetcheck_list_transactions',
        'budgetcheck_record_internal_debt', 'budgetcheck_record_internal_settlement', 'budgetcheck_reverse_internal_settlement',
        'budgetcheck_cancel_internal_debt', 'budgetcheck_read_internal_debt', 'budgetcheck_list_internal_debts',
    ];
    $client = setupClient($manager, $tools);
    $credential = LoginFactory::basic($manager);
    $workspaceId = id(writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Synthetic native debts ' . $tag, 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ]), 'workspace', 'id');
    $workspace = ['workspaceId' => $workspaceId];
    writeTool($client, 'budgetcheck_add_workspace_member', $workspace + ['userId' => $viewer, 'role' => 'viewer']);
    $base = [
        'title' => 'Equipment advance ' . $tag, 'debtorId' => $viewer, 'creditorId' => $manager,
        'amountMinor' => 12005, 'incurredOn' => $date,
    ] + $workspace;
    $debtId = id(writeTool($client, 'budgetcheck_record_internal_debt', $base, null, true), 'debt', 'id');
    $debtPath = 'api/internal-debts/' . $workspaceId . '/' . $debtId;
    $args = $workspace + ['debtId' => $debtId];
    $native = responseData(nativeDebt($credential, 'GET', $debtPath), 200);
    check($native['debt']['id'] === $debtId && $native['debt']['amountMinor'] === 12005, 'MCP-created debt did not reach the native app');
    $page = nativeDebt($credential, 'GET', 'debts?workspaceId=' . $workspaceId);
    check($page['status'] === 200 && str_contains($page['body'], 'Internal debts'), 'Native debt page did not render');

    $partial = writeTool($client, 'budgetcheck_record_internal_settlement', $args + ['amountMinor' => 3002, 'paidOn' => $date, 'settlementType' => 'expense_compensation', 'concept' => 'Verified fixture advance'], null, true);
    check($partial['debt']['outstandingMinor'] === 9003, 'Partial settlement leaves the wrong balance');
    $full = responseData(nativeDebt($credential, 'POST', $debtPath . '/settlements', ['amountMinor' => 9003, 'paidOn' => $date]), 200, 201);
    $settlementId = id($full, 'settlement', 'id');
    check($full['debt']['status'] === 'settled', 'Native settlement did not settle the debt');
    $mcp = readTool($client, 'budgetcheck_read_internal_debt', $args);
    check($mcp['debt']['status'] === 'settled' && count($mcp['settlements']) === 2, 'Native settlement did not appear once through MCP');
    $compensation = array_column($mcp['settlements'], null, 'id')[id($partial, 'settlement', 'id')];
    check($compensation['type'] === 'expense_compensation' && $compensation['concept'] === 'Verified fixture advance', 'Compensation lost its type or concept');
    $reversal = writeTool($client, 'budgetcheck_reverse_internal_settlement', $args + [
        'settlementId' => $settlementId, 'reason' => 'Synthetic settlement correction',
    ], null, true);
    check($reversal['debt']['outstandingMinor'] === 9003, 'MCP reversal changed the wrong native balance');
    $native = responseData(nativeDebt($credential, 'GET', $debtPath), 200);
    $payments = array_column($native['settlements'], null, 'id');
    check(count($payments) === 2 && $payments[$settlementId]['amountMinor'] === 9003, 'Original settlement was changed or lost');
    check($payments[$settlementId]['reversal']['reason'] === 'Synthetic settlement correction', 'Native history does not show the correction');

    $nativeDebt = responseData(nativeDebt($credential, 'POST', 'api/internal-debts?workspaceId=' . $workspaceId,
        array_replace($base, ['title' => 'Synthetic cancellation case'])), 200, 201);
    $nativeId = id($nativeDebt, 'debt', 'id');
    $mcp = readTool($client, 'budgetcheck_read_internal_debt', $workspace + ['debtId' => $nativeId]);
    check($mcp['debt']['title'] === 'Synthetic cancellation case', 'Native-created debt did not reach MCP');
    writeTool($client, 'budgetcheck_cancel_internal_debt', $workspace + ['debtId' => $nativeId, 'reason' => 'Synthetic cancelled debt']);
    $native = responseData(nativeDebt($credential, 'GET', 'api/internal-debts/' . $workspaceId . '/' . $nativeId), 200);
    check($native['debt']['status'] === 'cancelled', 'Native API did not see the cancellation');
    $ledger = readTool($client, 'budgetcheck_list_transactions', $workspace + ['from' => $date, 'to' => $date]);
    check($ledger['total'] === 0, 'Debt operations posted a transaction to the BudgetCheck ledger');

    $reader = setupClient($viewer, [
        'budgetcheck_read_internal_debt', 'budgetcheck_list_internal_debts', 'budgetcheck_record_internal_settlement',
    ]);
    $viewerPassword = LoginFactory::basic($viewer);
    $participant = readTool($reader, 'budgetcheck_read_internal_debt', $args);
    check($participant['debt']['id'] === $debtId && $participant['debt']['allowedActions'] === ['read'], 'Participant reads must not expose management actions');
    check(readTool($reader, 'budgetcheck_read_internal_debt', $args)['debt']['url'] !== '', 'Missing native debt page link');
    check(responseData(nativeDebt($viewerPassword, 'GET', $debtPath), 200)['debt'] === $participant['debt'], 'The native and MCP read views differ');
    check(!$reader->tool('budgetcheck_record_internal_settlement', $args + ['amountMinor' => 1, 'paidOn' => $date])->ok(), 'A participant could write through MCP');
    check(nativeDebt($viewerPassword, 'POST', $debtPath . '/settlements', ['amountMinor' => 1, 'paidOn' => $date])['status'] === 403, 'A participant could write through native HTTP');
    $other = 'non-party-' . $tag;
    check(Server::get(IUserManager::class)->createUser($other, bin2hex(random_bytes(24))) !== false, 'Could not create fixture non-participant');
    writeTool($client, 'budgetcheck_add_workspace_member', $workspace + ['userId' => $other, 'role' => 'viewer']);
    $otherReader = setupClient($other, ['budgetcheck_read_internal_debt', 'budgetcheck_list_internal_debts']);
    check(readTool($otherReader, 'budgetcheck_list_internal_debts', $workspace)['debts'] === [], 'Workspace listing leaked debts to an unrelated member');
    check(!$otherReader->tool('budgetcheck_read_internal_debt', $args)->ok(), 'An unrelated member read a debt through MCP');
    $otherCredential = LoginFactory::basic($other);
    check(responseData(nativeDebt($otherCredential, 'GET', 'api/internal-debts?workspaceId=' . $workspaceId), 200)['items'] === [], 'Native listing leaked debts to an unrelated viewer');
    check(nativeDebt($otherCredential, 'GET', $debtPath)['status'] === 403, 'Native debt API exposed a debt to an unrelated viewer');
    echo "MCP/native debt round trips, settlements, reversal, cancellation, replays, participant ACL and empty ledger verified\n";
    $nativeWorkspace = Server::get(WorkspaceService::class)->getForUser($workspaceId, $manager);
    $workspaceKey = hash('sha256', json_encode([$workspaceId, $nativeWorkspace['createdBy'], $nativeWorkspace['createdAt']], JSON_THROW_ON_ERROR));
    $epoch = time();
    addLegacyRow('mcp_bc_debts', [
        'id' => $debtId, 'workspace_id' => $workspaceId, 'workspace_key' => $workspaceKey,
        'title' => 'Archived separate liability', 'debtor_uid' => $viewer, 'creditor_uid' => $manager,
        'currency_code' => 'EUR', 'currency_decimals' => 2, 'amount_minor' => 9500, 'settled_minor' => 3000,
        'incurred_on' => $date, 'created_by' => $manager, 'created_at' => $epoch,
    ]);
    // Deliberately reuse two native numeric IDs in the independent legacy namespace.
    foreach ([[$settlementId, 3000], [$settlementId + 1, 1500]] as [$oldSettlementId, $amount]) {
        addLegacyRow('mcp_bc_settlements', [
            'id' => $oldSettlementId, 'debt_id' => $debtId, 'amount_minor' => $amount,
            'paid_on' => $date, 'created_by' => $manager, 'created_at' => $epoch,
        ]);
    }
    addLegacyRow('mcp_bc_settlement_reversals', [
        'settlement_id' => $settlementId + 1, 'reason' => 'Legacy duplicate', 'reversed_by' => $manager, 'reversed_at' => $epoch,
    ]);
    check(!$client->tool('budgetcheck_list_internal_debts', $workspace)->ok(), 'A workspace with pending import returned an incomplete debt list');
    $snapshot = responseData(nativeDebt($credential, 'GET', 'api/internal-debts?workspaceId=' . $workspaceId), 200);
    check(count($snapshot['items']) === 2, 'MCP read had the side effect of importing a legacy debt');
    check(migrateDebtFixture($workspaceId, $manager, false)['ready'] === 1, 'Debt rehearsal did not find the archived fixture');
    $migration = migrateDebtFixture($workspaceId, $manager, true);
    check($migration['migrated'] === 1 && count($migration['mappings']) === 1, 'Debt migration did not import or report the archived fixture');
    check(migrateDebtFixture($workspaceId, $manager, true)['alreadyMigrated'] === 1, 'Debt migration was not idempotent');
    $list = readTool($client, 'budgetcheck_list_internal_debts', $workspace)['debts'];
    $imported = array_filter($list, static fn (array $debt): bool => $debt['title'] === 'Archived separate liability');
    check(count($imported) === 1, 'Native import duplicated or lost the archived debt');
    $imported = array_values($imported)[0];
    check($migration['mappings'][0]['legacyDebtId'] === $debtId && $migration['mappings'][0]['nativeDebtId'] === $imported['id'], 'Migration reported the wrong source-to-native mapping');
    check($imported['id'] !== $debtId && $imported['settledMinor'] === 3000 && $imported['outstandingMinor'] === 6500, 'Imported debt overwrote a native ID or changed its balance');
    $history = readTool($client, 'budgetcheck_read_internal_debt', $workspace + ['debtId' => $imported['id']])['settlements'];
    $reversed = array_values(array_filter($history, static fn (array $record): bool => isset($record['reversal'])));
    check(count($history) === 2 && count($reversed) === 1 && $reversed[0]['amountMinor'] === 1500 && $reversed[0]['reversal']['reason'] === 'Legacy duplicate', 'Legacy reversal did not stay with its original settlement');
    $original = readTool($client, 'budgetcheck_read_internal_debt', $args)['debt'];
    check($original['id'] === $debtId && $original['title'] === $base['title'], 'Import overwrote the current native debt');
    $fresh = writeTool($client, 'budgetcheck_record_internal_debt', array_replace($base, ['title' => 'Native create after migration']));
    check($fresh['debt']['id'] !== $debtId && $fresh['debt']['id'] !== $imported['id'], 'Post-import native sequence is wrong');
    $ledger = readTool($client, 'budgetcheck_list_transactions', $workspace + ['from' => $date, 'to' => $date]);
    check($ledger['total'] === 0, 'Import added fictitious ledger transactions');
    echo "Debt migration collision, balances, history, no read side effects, repeated apply, and new sequence verified\n";

    $currentDebtIds = array_column($list, 'id');
    $currentDebtIds[] = $fresh['debt']['id'];
    $allSettlements = [id($partial, 'settlement', 'id'), $settlementId, ...array_column($history, 'id')];
    Server::get(WorkspaceDeletionService::class)->deleteWorkspace($workspaceId, $manager, $nativeWorkspace['name']);
    check(countDebtFixtureRows('bc_internal_debts', 'id', $currentDebtIds) === 0, 'Workspace deletion left native obligations');
    check(countDebtFixtureRows('bc_internal_debt_settlements', 'id', $allSettlements) === 0, 'Workspace deletion left native settlements');
    check(countDebtFixtureRows('bc_internal_debt_reversals', 'settlement_id', $allSettlements) === 0, 'Workspace deletion left native reversals');
    check(countDebtFixtureRows('mcp_bc_debts', 'id', [$debtId]) === 1, 'Workspace deletion removed the archived migration source');
    echo "Synthetic workspace deletion purged native debt children and retained the legacy archive\n";

} catch (\Throwable $failure) {
    fwrite(STDERR, $failure->getMessage() . PHP_EOL);
    exit(1);
}
