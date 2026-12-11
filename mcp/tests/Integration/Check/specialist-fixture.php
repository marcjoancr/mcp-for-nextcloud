<?php
/* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later */
declare(strict_types=1);

use OCA\Mcp\Access\Policy\Transactions\PolicyTransaction;
use OCA\Mcp\Db\ToolGrantsMapper;
use OCA\Mcp\Tests\Integration\Support\McpClient;
use OCP\Server;

function denySpecialistRead(string $uid, string $tool): void {
    $grants = Server::get(ToolGrantsMapper::class);
    Server::get(PolicyTransaction::class)->runInternal([$uid], static fn () => null, static function () use ($uid, $tool, $grants): bool {
        $grants->set('user', $uid, $tool, 'deny');
        return true;
    });
}

function verifyMaintenanceStockCross(McpClient $client, string $uid): void {
    $customer = Server::get(\OCA\MaintenanceCheck\Service\CustomerService::class)->create($uid, [
        'name' => 'Synthetic maintenance customer',
    ]);
    $order = writeTool($client, 'maintenancecheck_create_work_order_draft', [
        'customerId' => $customer['id'], 'title' => 'Rehearsal stock issue order',
    ], true)['workOrder'];
    $location = writeTool($client, 'inventorycheck_create_location', [
        'code' => 'MCP-MAINT-STOCK', 'name' => 'Synthetic maintenance shelf', 'kind' => 'warehouse',
    ])['id'];
    $item = writeTool($client, 'inventorycheck_create_item', [
        'sku' => 'MCP-MAINT-ITEM', 'name' => 'Synthetic spare part', 'uom' => 'each',
    ])['id'];
    $movementScope = ['itemId' => $item, 'locationId' => $location];
    writeTool($client, 'inventorycheck_post_stock_movement', $movementScope + [
        'direction' => 'receive', 'quantity' => 4,
    ]);
    $issue = writeTool($client, 'inventorycheck_issue_to_maintenance', $movementScope + [
        'destinationId' => $order['id'], 'quantity' => 2,
    ], true);
    $historyTool = 'inventorycheck_list_movement_history';
    $filtered = ['maintenanceId' => $order['id']] + $movementScope;
    $history = readTool($client, $historyTool, $filtered);
    check($issue['destinationId'] === $order['id'] && $history['total'] === 1
        && array_column($history['items'], 'id') === [$issue['movementId']]
        && (float)$history['items'][0]['qtyDelta'] === -2.0,
        'The work order did not recover its exact native stock movement and quantity.');
    $broad = readTool($client, $historyTool, $movementScope);
    check($broad['total'] === 2 && !isset($broad['items'][0]['refId']),
        'Broad stock history disclosed an unrequested external order reference.');
    denySpecialistRead($uid, 'maintenancecheck_read_work_order');
    check(!$client->tool($historyTool, $filtered)->ok(), 'The destination read grant did not protect stock readback.');
    echo "MaintenanceCheck to InventoryCheck restored the exact stock issue and denied readback after grant loss.\n";
}

function verifyDefectTicketCross(McpClient $client, string $uid): void {
    $forms = Server::get(\OCA\DefectCheck\Service\FormService::class);
    $slug = 'mcp-incident-rehearsal';
    $form = $forms->createFromPreset(['slug' => $slug, 'title' => ['en' => 'Synthetic incident']], [[
        'key' => 'incident', 'type' => 'text', 'label' => ['en' => 'Description'], 'required' => true,
    ]]);
    $forms->publish($form);
    $published = readTool($client, 'defectcheck_read_published_form', ['slug' => $slug])['form'];
    $submit = 'defectcheck_submit_report';
    $arguments = [
        'slug' => $slug, 'schemaVersion' => $published['schemaVersion'],
        'answers' => [['key' => 'incident', 'value' => 'Synthetic broken part']],
    ];
    $plan = readTool($client, $submit, $arguments);
    check(($plan['requiresConfirmation'] ?? false) === true, 'An incident could be submitted without approval.');
    $confirmed = $arguments + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
    $result = readTool($client, $submit, $confirmed);
    $report = $result['report'];
    $retry = readTool($client, $submit, $confirmed);
    check($result['operation']['state'] === 'succeeded' && $retry['operation']['replayed'] === true
        && $retry['report'] === $report, 'The same confirmation did not recover the original native incident.');
    $scope = ['reportId' => $report['id']];
    $tool = 'defectcheck_read_linked_ticket';
    $link = readTool($client, $tool, $scope);
    $related = Server::get(\OCA\DefectCheck\Db\ReportMapper::class)->findByIdOrNull($report['id']);
    check($report['ticketCreated'] && $link['reportId'] === $report['id']
        && $link['referenceCode'] === $report['referenceCode'] && $link['ticket']['id'] === (int)$related->getTicketId()
        && $link['ticket']['number'] !== '', 'The report did not recover the exact TicketCheck record.');
    $policy = Server::get(\OCA\Mcp\Access\Grants\GrantPolicy::class);
    $policy->setGrant($uid, 'ticketcheck', 'read', false);
    check(!$client->tool($tool, $scope)->ok(), 'Ticket status escaped after supplemental grant removal.');
    echo "DefectCheck submitted one report, recovered its TicketCheck identity on replay and enforced both apps' read permissions.\n";
}

function verifyExpenseProjectCross(McpClient $client, string $uid): void {
    $projectId = writeTool($client, 'projectcheck_create_internal_project', ['name' => 'Synthetic expense project'])['project']['id'];
    $lifecycle = Server::get(\OCA\ExpenseCheck\Service\ClaimLifecycleService::class);
    $mapper = Server::get(\OCA\ExpenseCheck\Db\ClaimMapper::class);
    $day = new DateTime('2026-03-10 12:00:00', new DateTimeZone('UTC'));
    // Native mapped fixtures isolate the aggregate from any live approval chain or notification configuration.
    foreach ([['EUR', 'approved', 6100], ['EUR', 'settled', 900], ['EUR', 'submitted', 10000], ['USD', 'approved', 3800]] as $i => [$currency, $state, $amount]) {
        $claim = $lifecycle->createDraft('fixture-party', 'Synthetic private claim '.$i, $currency);
        $claim->setStatus($state);
        $claim->setPcProjectId($projectId);
        $claim->setTotalMinor($amount);
        $claim->setSubmittedAt($day);
        $mapper->update($claim);
    }
    $split = $lifecycle->createDraft('fixture-party', 'Synthetic split claim', 'EUR');
    $settings = Server::get(\OCA\ExpenseCheck\Service\CategoryService::class);
    $category = $settings->saveCategory(null, ['code' => 'MCP-RECEIPT', 'name' => 'Synthetic receipt category', 'active' => true], $uid);
    $center = $settings->saveCostCenter(null, ['code' => 'MCP-CENTER', 'name' => 'Synthetic cost center', 'active' => true], $uid);
    $costCenter = ['cost_center_id' => $center->getId()];
    Server::get(\OCA\ExpenseCheck\Service\ClaimLineService::class)->addLine($split, [
        'line_type' => 'receipt', 'occurred_on' => $day->format('Y-m-d'), 'category_id' => $category->getId(),
        'amount' => '100.00', 'merchant' => 'Synthetic merchant',
    ], [
        $costCenter + ['amount_minor' => 4000, 'pc_project_id' => $projectId],
        $costCenter + ['amount_minor' => 6000, 'pc_project_id' => null],
    ], 'fixture-party');
    $split->setStatus('approved');
    $split->setPcProjectId($projectId);
    $split->setSubmittedAt($day);
    $mapper->update($split);
    $tool = 'expensecheck_read_project_expense_totals';
    $args = ['projectId' => $projectId, 'from' => '2026-03-10', 'to' => '2026-03-10'];
    $items = readTool($client, $tool, $args)['items'];
    $totals = array_column($items, 'approvedTotalMinor', 'currency');
    check(count($items) === 2 && $totals['EUR'] === 11000 && $totals['USD'] === 3800
        && array_keys($items[0]) === ['projectId', 'period', 'approvedTotalMinor', 'currency']
        && readTool($client, $tool, ['from' => '2026-03-11', 'to' => '2026-03-11'] + $args)['items'] === [],
        'The specialist aggregate lost the tagging precedence, historic direct links, date bounds or currency isolation.');
    check(!$client->tool($tool, ['projectId' => 999999999] + $args)->ok(), 'A nonexistent project returned expense totals.');
    Server::get(\OCA\Mcp\Access\Grants\GrantPolicy::class)->setGrant($uid, 'projectcheck', 'read', false);
    check(!$client->tool($tool, $args)->ok(), 'The project grant did not protect the expense aggregate.');
    echo "ExpenseCheck returned exact approved and settled native allocations plus unmapped legacy claim totals by project and currency, gated by current ProjectCheck access.\n";
}

function verifyExpense104(McpClient $client, string $uid): void {
    check(Server::get(\OCP\App\IAppManager::class)->getAppVersion('expensecheck') === '1.0.4',
        'This rehearsal requires the unmodified ExpenseCheck 1.0.4 release.');
    $totals = 'expensecheck_read_project_expense_totals';
    $reimbursementTools = ['budgetcheck_link_expense_reimbursement', 'budgetcheck_read_expense_reimbursement_link'];
    // Grant the hidden tools explicitly so the diagnostic reaches the native gate.
    $grants = Server::get(ToolGrantsMapper::class);
    Server::get(PolicyTransaction::class)->runInternal([$uid], static fn () => null, static function () use ($uid, $totals, $reimbursementTools, $grants): bool {
        foreach ([$totals, ...$reimbursementTools] as $tool) {
            $grants->set('user', $uid, $tool, 'allow');
        }
        return true;
    });
    $status = readTool($client, 'mcp_status')['check'];
    $supported = ['expensecheck_list_own_expenses', 'expensecheck_list_own_receipt_items',
        'expensecheck_create_own_expense_draft', 'expensecheck_file_own_inbox_receipt'];
    foreach ($supported as $tool) {
        check($status['expensecheck'][$tool]['state'] === 'available',
            $tool . ' is not available on the official package: ' . $status['expensecheck'][$tool]['state']);
    }
    check($status['expensecheck'][$totals]['state'] === 'native_extension_required',
        'Allocation totals diagnostic: ' . $status['expensecheck'][$totals]['state']);
    foreach ($reimbursementTools as $tool) {
        check($status['budgetcheck'][$tool]['state'] === 'native_extension_required',
            $tool . ' diagnostic: ' . $status['budgetcheck'][$tool]['state']);
    }
    check(!$client->tool('expensecheck_read_project_expense_totals', ['projectId' => 1])->ok()
        && !$client->tool('budgetcheck_read_expense_reimbursement_link', ['workspaceId' => 1, 'transactionId' => 1])->ok()
        && !$client->tool('budgetcheck_link_expense_reimbursement', ['workspaceId' => 1, 'transactionId' => 1, 'claimId' => 1])->ok(),
        'A direct call bypassed the discovery gates.');

    $draft = writeTool($client, 'expensecheck_create_own_expense_draft', [
        'title' => 'Synthetic 1.0.4 compatibility draft', 'currency' => 'EUR',
    ], true)['claim'];
    $ownerScope = ['claimId' => $draft['id']];
    $lifecycle = Server::get(\OCA\ExpenseCheck\Service\ClaimLifecycleService::class);
    $claim = $lifecycle->loadVisible($draft['id'], $uid);
    $foreign = $lifecycle->createDraft('fixture-party', 'Synthetic private claim', 'EUR');
    $items = readTool($client, 'expensecheck_list_own_expenses')['items'];
    check($claim->getUserId() === $uid && $claim->getStatus() === 'draft' && array_column($items, 'id') === [$draft['id']],
        'Draft replay did not preserve the exact native expense or the list included another user’s claim.');

    $categories = Server::get(\OCA\ExpenseCheck\Service\CategoryService::class);
    $category = $categories->saveCategory(null, ['code' => 'MCP-COMPAT-104', 'name' => 'Synthetic expense', 'active' => true], $uid);
    $center = $categories->saveCostCenter(null, ['code' => 'MCP-104-CENTER', 'name' => 'Synthetic cost center', 'active' => true], $uid);
    $line = Server::get(\OCA\ExpenseCheck\Service\ClaimLineService::class)->addLine($claim, [
        'line_type' => 'receipt', 'occurred_on' => '2026-03-10', 'category_id' => $category->getId(),
        'amount' => '25.00', 'reimbursable' => true,
    ], [['cost_center_id' => $center->getId(), 'amount_minor' => 2500]], $uid);
    $files = Server::get(\OCA\ExpenseCheck\Service\AttachmentService::class);
    $receipt = $files->store($uid, null, null, 'inbox', 'synthetic-own.pdf', 'application/pdf', "%PDF-1.4\n%%EOF\n");
    $foreignReceipt = $files->store('fixture-party', null, null, 'inbox', 'synthetic-foreign.pdf', 'application/pdf', "%PDF-1.4\n%%EOF\n");
    $list = 'expensecheck_list_own_receipt_items';
    $file = 'expensecheck_file_own_inbox_receipt';
    $filing = $ownerScope + ['receiptId' => $receipt->getId(), 'lineId' => $line->getId()];
    $inbox = readTool($client, $list)['attachments'];
    check(array_column($inbox, 'id') === [$receipt->getId()]
        && !$client->tool($list, ['claimId' => $foreign->getId()])->ok()
        && !$client->tool($file, ['receiptId' => $foreignReceipt->getId()] + $filing)->ok(),
        'An expense or inbox receipt owned by another user became visible or writable.');
    $plan = readTool($client, $file, $filing);
    check(($plan['requiresConfirmation'] ?? false) === true && array_column(readTool($client, $list)['attachments'], 'id') === [$receipt->getId()],
        'Preparing receipt filing moved the receipt before confirmation.');
    $confirmed = $filing + ['confirm' => true, 'plan_state' => $plan['plan_state'], 'operation_id' => $plan['operation_id']];
    $result = readTool($client, $file, $confirmed);
    $replay = readTool($client, $file, $confirmed);
    $filed = $result['receipt'];
    check(($result['operation']['state'] ?? null) === 'succeeded' && ($replay['operation']['replayed'] ?? false) === true
        && $replay['receipt'] === $filed && $filed['id'] === $receipt->getId() && $filed['lineId'] === $line->getId()
        && array_column(readTool($client, $list, $ownerScope)['attachments'], 'id') === [$receipt->getId()]
        && readTool($client, $list)['attachments'] === [],
        'Filing or replay duplicated the receipt or lost its native line.');

    Server::get(\OCA\Mcp\Access\Grants\GrantPolicy::class)->setGrant($uid, 'files', 'read', false);
    check(!$client->tool($file, $filing)->ok(), 'Receipt filing bypassed the supplemental Files permission.');
    echo "Official ExpenseCheck 1.0.4 lists only own expenses and receipts, creates and files once on replay, and enforces the Files and native capability gates.\n";
}

function verifyScopedPendingWork(McpClient $client, string $uid): void {
    $projectCheckClient = writeTool($client, 'projectcheck_create_customer', ['name' => 'Scoped pending client'])['customer']['id'];
    $crmWorkspace = readTool($client, 'customercheck_list_workspaces')['workspaces'][0]['id'];
    $company = writeTool($client, 'customercheck_create_company', ['workspaceId' => $crmWorkspace, 'name' => 'Scoped pending client', 'country' => 'ES'])['company']['id'];
    $customer = ['workspaceId' => $crmWorkspace, 'companyId' => $company];
    writeTool($client, 'customercheck_link_projectcheck_customer', $customer + ['existingPcCustomerId' => $projectCheckClient]);
    $terms = writeTool($client, 'customercheck_append_commercial_terms', $customer + [
        'expectedRevision' => 0, 'priceStatus' => 'agreed', 'amountCents' => 30000,
        'billingCadence' => 'monthly', 'effectiveDateStatus' => 'unknown',
    ])['seriesId'];
    $project = ['projectId' => writeTool($client, 'projectcheck_create_project', ['customerId' => $projectCheckClient, 'name' => 'Scoped pending project'])['project']['id']];
    $second = writeTool($client, 'projectcheck_create_project', ['customerId' => $projectCheckClient, 'name' => 'Second scoped project'])['project']['id'];
    writeTool($client, 'projectcheck_create_internal_project', ['name' => 'Unrelated internal work']);
    $budget = ['workspaceId' => writeTool($client, 'budgetcheck_create_workspace', [
        'name' => 'Scoped pending economic records', 'type' => 'project', 'currencyCode' => 'EUR',
        'projectStartDate' => '2026-01-01', 'projectEndDate' => '2026-12-31',
    ])['workspace']['id']];
    writeTool($client, 'budgetcheck_link_project_workspace', $project + $budget + ['requestKey' => 'scoped-pending-link']);
    $counterparty = writeTool($client, 'budgetcheck_create_counterparty', $budget + ['name' => 'Scoped pending payer'])['payee']['id'];
    $doc = writeTool($client, 'budgetcheck_create_economic_document', $budget + [
        'counterpartyPayeeId' => $counterparty, 'direction' => 'income', 'reference' => 'PENDING-FIXTURE',
        'issueDate' => '2026-11-15', 'requestKey' => 'scoped-pending-document',
        'lines' => [['description' => 'Synthetic service', 'baseMinor' => 10000, 'taxMinor' => 2100]],
    ])['document']['id'];
    writeTool($client, 'budgetcheck_record_economic_document_payment', $budget + [
        'documentId' => $doc, 'amountMinor' => 5000, 'requestKey' => 'scoped-pending-payment',
    ]);

    $account = writeTool($client, 'budgetcheck_create_treasury_account', $budget + [
        'name' => 'Scoped pending cash', 'scope' => 'common', 'currencyCode' => 'EUR',
        'openingBalanceMinor' => 0, 'openingEffectiveDate' => '2026-01-01',
    ])['account']['id'];
    $forecast = $budget + ['accountId' => $account, 'expectedDate' => null];
    $outgoing = writeTool($client, 'budgetcheck_create_cash_commitment', $forecast + [
        'direction' => 'outflow', 'amountMinor' => 2000, 'commitmentIdentity' => 'scoped-pending-expected-payment',
    ], true)['commitment']['id'];
    $receipts = [];
    foreach ([50000, 30000, 14000] as $amount) {
        $receipts[] = writeTool($client, 'budgetcheck_create_cash_commitment', $forecast + [
            'direction' => 'inflow', 'amountMinor' => $amount, 'commitmentIdentity' => 'scoped-pending-expected-receipt-' . $amount,
        ], true)['commitment']['id'];
    }

    $projectTool = 'projectcheck_read_project_pending_work';
    $customerTool = 'customercheck_read_customer_pending_work';
    $byProject = readTool($client, $projectTool, $project)['sources'];
    $byCustomer = readTool($client, $customerTool, $customer + ['projectLimit' => 1])['sources'];
    $items = $byProject['economicDocuments']['items'];
    check($byProject['project']['reason'] === 'commercial_price_unknown'
        && count($items) === 1 && $items[0]['id'] === $doc && $items[0]['outstandingMinor'] === 7100
        && $items[0]['reasons'] === ['collection_pending']
        && str_contains($items[0]['recordUrl'], '/apps/budgetcheck/api/workspaces/' . $budget['workspaceId'] . '/documents/' . $doc)
        && str_contains($byCustomer['commercialTerms']['items'][0]['recordUrl'], '/commercial-terms')
        && $byCustomer['commercialTerms']['items'][0]['id'] === $terms,
        'The new reports lost a scoped native identity, URL or the exact outstanding amount.');
    check($byCustomer['projects']['nextOffset'] === 1
        && $byCustomer['projects']['items'][0]['sources']['economicDocuments']['items'] === $items,
        'The customer report lost its independent project cursor or returned different economic records.');
    $expected = $byProject['expectedReceipts'];
    check($expected['status'] === 'available' && !$expected['hasMore']
        && array_column($expected['items'], 'id') === $receipts
        && array_sum(array_column($expected['items'], 'amountMinor')) === 94000
        && $expected['items'][0]['expectedDate'] === null && $expected['items'][0]['dueState'] === 'unknown_date'
        && str_contains($expected['items'][0]['recordUrl'], '/apps/budgetcheck/api/workspaces/' . $budget['workspaceId'] . '/treasury/commitments/' . $receipts[0])
        && $byCustomer['projects']['items'][0]['sources']['expectedReceipts'] === $expected,
        'The reports disagreed on expected receipts, included an outgoing payment or lost the native record links.');
    $first = readTool($client, $customerTool, $customer + ['receiptsLimit' => 1])['sources']['projects']['items'][0]['sources']['expectedReceipts'];
    check($first['status'] === 'available' && $first['items'] === [] && $first['hasMore'] && $first['nextAfterId'] === $outgoing,
        'Filtering out an expected payment lost the native cursor.');
    $afterOutgoing = readTool($client, $projectTool, $project + ['receiptsAfterId' => $first['nextAfterId'], 'receiptsLimit' => 1])['sources']['expectedReceipts'];
    check(array_column($afterOutgoing['items'], 'id') === [$receipts[0]] && $afterOutgoing['nextAfterId'] === $receipts[0],
        'The project report did not continue the receipt page independently.');
    $next = readTool($client, $customerTool, $customer + ['projectOffset' => 1])['sources']['projects'];
    check(array_column($next['items'], 'projectId') === [$second] && !$next['hasMore'],
        'The exact customer project page returned an unrelated project.');
    denySpecialistRead($uid, 'budgetcheck_read_treasury_cash_outlook');
    $restrictedReceipts = readTool($client, $projectTool, $project)['sources'];
    check($restrictedReceipts['expectedReceipts']['status'] === 'unavailable'
        && !isset($restrictedReceipts['expectedReceipts']['items'])
        && $restrictedReceipts['economicDocuments']['items'] === $items,
        'Removing permission to read cash outlook revealed expected receipts or hid authorized document amounts.');
    denySpecialistRead($uid, 'budgetcheck_read_economic_document');
    $restricted = readTool($client, $projectTool, $project)['sources'];
    check($restricted['economicDocuments']['status'] === 'partial' && $restricted['economicDocuments']['items'] === []
        && $restricted['project']['status'] === 'available',
        'The project report retained restricted document data or equated inaccessible details with full coverage.');
    denySpecialistRead($uid, 'projectcheck_read_project');
    $scoped = readTool($client, $customerTool, $customer)['sources'];
    check($scoped['projects']['status'] === 'partial' && $scoped['projects']['items'] === []
        && $scoped['commercialTerms']['items'][0]['id'] === $terms,
        'Removing ProjectCheck access hid commercial work or retained restricted project identities.');
    echo "Customer and project pending work returned separate native expected receipts and outstanding documents, preserved pagination and respected revoked source grants.\n";
}
