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

use OCA\BudgetCheck\Service\TransactionService;
use OCA\BudgetCheck\Service\WorkspaceService;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptLinks;
use OCA\Mcp\Tests\Integration\Support\Credential;
use OCA\Mcp\Tests\Integration\Support\Http;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUserManager;

function webAttachments(Credential $credential, int $transaction): array {
    $reply = Http::request('GET', Http::BASE . '/index.php/apps/budgetcheck/api/transactions/' . $transaction . '/attachments', [
        'Authorization: ' . $credential->authorization(),
        'OCS-APIRequest: true',
    ]);
    check($reply['status'] === 200, 'BudgetCheck web attachment list returned HTTP ' . $reply['status']);
    return json_decode($reply['body'], true, flags: JSON_THROW_ON_ERROR);
}

function webUpload(Credential $credential, int $transaction, string $testPdf): int {
    $handle = curl_init(Http::BASE . '/index.php/apps/budgetcheck/api/transactions/' . $transaction . '/attachments');
    curl_setopt_array($handle, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => ['file' => new CURLFile($testPdf, 'application/pdf', 'native-upload.pdf')],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: ' . $credential->authorization(), 'OCS-APIRequest: true'],
    ]);
    $body = curl_exec($handle);
    $status = (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    check(in_array($status, [200, 201], true), 'BudgetCheck web upload returned HTTP ' . $status);
    $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    return id($data, 'attachment', 'id');
}

function runMigration(int $workspace, string $manager, bool $apply): array {
    $cmd = [PHP_BINARY, 'occ', 'mcp:budgetcheck:migrate-receipts', (string)$workspace, $manager];
    if ($apply) {
        $cmd[] = '--apply';
    }
    $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    check(is_resource($process), 'Could not start the migration command');
    $output = trim(stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);
    check(in_array($code, [0, 1], true), 'Migration command failed to execute');
    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

function seedLegacyReceipt(int $workspace, int $transaction, int $fileId, string $etag, string $uid): void {
    $key = BudgetCheckReceiptLinks::workspaceKey(Server::get(WorkspaceService::class)->getForUser($workspace, $uid));
    $row = Server::get(TransactionService::class)->loadForWorkspace($transaction, $workspace);
    $identity = hash('sha256', json_encode([(int)$row['id'], $row['created_by'], $row['created_at']], JSON_THROW_ON_ERROR));
    $db = Server::get(IDBConnection::class);
    $qb = $db->getQueryBuilder();
    $qb->insert('mcp_bc_receipt_links')->values([
        'workspace_key' => $qb->createNamedParameter($key),
        'transaction_id' => $qb->createNamedParameter($transaction),
        'transaction_key' => $qb->createNamedParameter($identity),
        'file_id' => $qb->createNamedParameter($fileId),
        'file_etag' => $qb->createNamedParameter($etag),
        'linked_by' => $qb->createNamedParameter($uid),
        'linked_at' => $qb->createNamedParameter(time()),
    ])->executeStatement();
}

function testUpgrade(string $mode): void {
    $actor = 'audit-admin';
    $proof = '/tmp/check-upgrade-receipts.json';
    if ($mode === 'seed') {
        $policy = Server::get(GrantPolicy::class);
        $policy->setGlobalEnabled(true);
        $policy->setGrant($actor, 'files', 'read', true);
        $client = setupClient($actor, [
            'budgetcheck_create_workspace', 'budgetcheck_create_category',
            'budgetcheck_create_transaction', 'budgetcheck_attach_transaction_receipt', 'budgetcheck_list_transactions',
        ]);
        $date = date('Y-m-d');
        $workspace = id(writeTool($client, 'budgetcheck_create_workspace', [
            'name' => 'Synthetic released data', 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
        ]), 'workspace', 'id');
        $scope = ['workspaceId' => $workspace];
        $category = id(writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Synthetic', 'type' => 'expense']), 'category', 'id');
        $transaction = id(writeTool($client, 'budgetcheck_create_transaction', $scope + [
            'categoryId' => $category, 'direction' => 'expense', 'bookingDate' => $date, 'amountMinor' => 100, 'title' => 'Synthetic legacy booking',
        ]), 'transactionId');
        $file = Server::get(IRootFolder::class)->getUserFolder($actor)->newFile('released-fixture.txt', 'Synthetic true-legacy file');
        writeTool($client, 'budgetcheck_attach_transaction_receipt', $scope + ['transactionId' => $transaction, 'fileId' => $file->getId()]);
        $credential = LoginFactory::basic($actor);
        check(webAttachments($credential, $transaction)['attachments'] === [], 'Baseline unexpectedly showed a legacy reference in the native UI');
        file_put_contents($proof, json_encode([$workspace, $transaction, $file->getId(), $date], JSON_THROW_ON_ERROR));
        echo "Released MCP wrote a legacy receipt and native BudgetCheck did not list it\n";
        return;
    }
    [$workspace, $transaction, $fileId, $date] = json_decode(file_get_contents($proof), true, flags: JSON_THROW_ON_ERROR);
    $counts = runMigration($workspace, $actor, false);
    if ($counts['ready'] === 1) {
        check(runMigration($workspace, $actor, true)['migrated'] === 1, 'Upgrade apply did not migrate the released receipt');
    } else {
        check($counts['alreadyMigrated'] === 1, 'Upgrade rehearsal did not find the original released receipt');
    }
    check(runMigration($workspace, $actor, true)['alreadyMigrated'] === 1, 'Upgrade apply retry lost its checkpoint');
    $credential = LoginFactory::basic($actor);
    $web = webAttachments($credential, $transaction)['attachments'];
    check(count($web) === 1 && $web[0]['sourceFileId'] === $fileId, 'Updated native UI did not list the original released receipt');
    $client = new McpClient($credential);
    $mcp = readTool($client, 'budgetcheck_list_transactions', [
        'workspaceId' => $workspace, 'from' => $date, 'to' => $date, 'includeReceipts' => true,
    ])['transactions'][0]['receipts'];
    check(count($mcp) === 1 && $mcp[0]['id'] === $web[0]['id'], 'Updated MCP and native UI disagree about imported receipt');
    $source = Server::get(IRootFolder::class)->getUserFolder($actor)->get('released-fixture.txt');
    check($source->getId() === $fileId && $source->getContent() === 'Synthetic true-legacy file', 'The original file changed');
    echo "Real upgrade, preview, migration, retry, native visibility, and original source verified\n";
}

try {
    if (isset($argv[1])) {
        check(in_array($argv[1], ['seed', 'check'], true), 'Expected seed or check mode');
        testUpgrade($argv[1]);
        exit(0);
    }
    $manager = 'audit-admin';
    $tag = bin2hex(random_bytes(5));
    $date = date('Y-m-d');
    Server::get(GrantPolicy::class)->setGlobalEnabled(true);
    Server::get(GrantPolicy::class)->setGrant($manager, 'files', 'read', true);
    $budgetTools = array_filter(
        Server::get(ToolRegistry::class)->administrableDefinitions(),
        static fn (array $def): bool => $def['module'] === 'budgetcheck',
    );
    check(in_array('budgetcheck_attach_transaction_receipt', array_column($budgetTools, 'name'), true), 'Patched attachment tool missing');
    $client = setupClient($manager, array_column($budgetTools, 'name'));
    $nativeCredential = LoginFactory::basic($manager);
    $workspace = id(writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Synthetic receipt audit ' . $tag, 'type' => 'household', 'currencyCode' => 'EUR', 'timezone' => 'Europe/Madrid',
    ]), 'workspace', 'id');
    $scope = ['workspaceId' => $workspace];
    $category = id(writeTool($client, 'budgetcheck_create_category', $scope + ['name' => 'Supplies', 'type' => 'expense']), 'category', 'id');
    $transaction = id(writeTool($client, 'budgetcheck_create_transaction', $scope + [
        'categoryId' => $category, 'direction' => 'expense', 'bookingDate' => $date, 'amountMinor' => 1250, 'title' => 'Synthetic receipt transaction',
    ]), 'transactionId');

    $root = Server::get(IRootFolder::class);
    $home = $root->getUserFolder($manager);
    $source = $home->newFile('source-' . $tag . '.txt', 'Synthetic receipt original');
    $attach = $scope + ['transactionId' => $transaction, 'fileId' => $source->getId()];
    $list = $scope + ['from' => $date, 'to' => $date, 'includeReceipts' => true];
    check(readTool($client, 'budgetcheck_list_transactions', $list)['transactions'][0]['receipts'] === [], 'Initial attachment list is not empty');
    $outcome = writeTool($client, 'budgetcheck_attach_transaction_receipt', $attach, $source->getName(), true);
    $attachmentId = id($outcome, 'receipt', 'id');
    $web = webAttachments($nativeCredential, $transaction);
    check(($web['attachments'][0]['id'] ?? null) === $attachmentId, 'BudgetCheck web list does not show the MCP reference');
    check(($web['attachments'][0]['sourceFileId'] ?? null) === $source->getId(), 'BudgetCheck web list references the wrong source');
    check(str_contains($web['attachments'][0]['downloadUrl'], '/f/' . $source->getId()), 'Native attachment open action does not target Files');
    $open = Http::request('GET', $web['attachments'][0]['downloadUrl'], ['Authorization: ' . $nativeCredential->authorization()]);
    check(in_array($open['status'], [200, 302, 303], true), 'Files could not open the authorized native link');
    check(count($web['attachments']) === 1, 'MCP replay duplicated the native reference');
    $read = readTool($client, 'budgetcheck_list_transactions', $list)['transactions'][0]['receipts'];
    check(count($read) === 1 && $read[0]['id'] === $attachmentId, 'MCP transaction list cannot read the native reference');
    check(!$client->tool('budgetcheck_attach_transaction_receipt', $attach)->ok(), 'New duplicate MCP plan was accepted');
    echo "MCP attachment, replay, and native web data OK\n";

    $viewer = 'audit-viewer-' . $tag;
    check(Server::get(IUserManager::class)->createUser($viewer, bin2hex(random_bytes(24))) !== false, 'Could not create fixture viewer');
    writeTool($client, 'budgetcheck_add_workspace_member', $scope + ['userId' => $viewer, 'role' => 'viewer']);
    Server::get(GrantPolicy::class)->setGrant($viewer, 'files', 'read', true);
    $reviewer = setupClient($viewer, ['budgetcheck_list_transactions', 'budgetcheck_attach_transaction_receipt']);
    $viewerFile = $root->getUserFolder($viewer)->newFile('viewer-receipt.txt', 'Synthetic viewer file');
    check(!$reviewer->tool('budgetcheck_attach_transaction_receipt',
        $scope + ['transactionId' => $transaction, 'fileId' => $viewerFile->getId()])->ok(), 'A viewer could link a file');
    check(webAttachments(LoginFactory::basic($viewer), $transaction)['attachments'] === [], 'Native API disclosed a private Files reference');
    check(readTool($reviewer, 'budgetcheck_list_transactions', $list)['transactions'][0]['receipts'] === [], 'MCP disclosed a private Files reference');
    echo "Native and MCP private source filtering OK\n";

    $pdf = tempnam(sys_get_temp_dir(), 'budget-audit-');
    try {
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
        $nativeId = webUpload($nativeCredential, $transaction, $pdf);
        $read = readTool($client, 'budgetcheck_list_transactions', $list)['transactions'][0]['receipts'];
        check(in_array($nativeId, array_column($read, 'id'), true), 'MCP does not list the native web upload');
    } finally {
        unlink($pdf);
    }
    echo "Native web upload appears in MCP OK\n";

    $legacy = $home->newFile('legacy-' . $tag . '.txt', 'Synthetic archived source');
    $changed = $home->newFile('changed-' . $tag . '.txt', 'Original contents');
    seedLegacyReceipt($workspace, $transaction, $legacy->getId(), $legacy->getEtag(), $manager);
    seedLegacyReceipt($workspace, $transaction, $changed->getId(), $changed->getEtag(), $manager);
    // The primary storage may derive ETags from the modification time to the second.
    usleep(1100000);
    $changed->putContent('New contents with a different size');
    check($changed->getEtag() !== '', 'Fixture ETag is unavailable');
    $before = count(webAttachments($nativeCredential, $transaction)['attachments']);
    $dryRun = runMigration($workspace, $manager, false);
    check($dryRun === [
        'ready' => 1, 'migrated' => 0, 'alreadyMigrated' => 0, 'needsReview' => 1,
    ], 'Unexpected migration rehearsal counts: ' . json_encode($dryRun, JSON_THROW_ON_ERROR));
    check(count(webAttachments($nativeCredential, $transaction)['attachments']) === $before, 'Migration rehearsal wrote a reference');
    check(runMigration($workspace, $manager, true) === [
        'ready' => 0, 'migrated' => 1, 'alreadyMigrated' => 0, 'needsReview' => 1,
    ], 'Safe migration did not import exactly one receipt');
    $web = webAttachments($nativeCredential, $transaction)['attachments'];
    $matches = array_values(array_filter($web, static fn (array $attachment): bool => ($attachment['sourceFileId'] ?? null) === $legacy->getId()));
    check(count($matches) === 1, 'Qualified legacy link was not visible in BudgetCheck');
    check(runMigration($workspace, $manager, true)['alreadyMigrated'] === 1, 'Legacy replay did not use checkpoint');
    $remove = Http::request('DELETE', Http::BASE . '/index.php/apps/budgetcheck/api/transaction-attachments/' . $matches[0]['id'], [
        'Authorization: ' . $nativeCredential->authorization(), 'OCS-APIRequest: true',
    ]);
    check(in_array($remove['status'], [200, 204], true), 'The native UI endpoint could not unlink the receipt');
    check(runMigration($workspace, $manager, true)['alreadyMigrated'] === 1, 'Unlinked attachment was re-imported');
    check($legacy->getContent() === 'Synthetic archived source', 'Unlink modified or removed the original Files object');
    check(count(webAttachments($nativeCredential, $transaction)['attachments']) === $before, 'Unlinked reference is still visible');
    $read = readTool($client, 'budgetcheck_list_transactions', $list)['transactions'][0]['receipts'];
    check(!in_array($matches[0]['id'], array_column($read, 'id'), true), 'Native unlink was not reflected in MCP');
    echo "Legacy rehearsal, import, repeat, native unlink, MCP refresh and original file preservation OK\n";
} catch (\Throwable $failure) {
    fwrite(STDERR, $failure->getMessage() . PHP_EOL);
    exit(1);
}
