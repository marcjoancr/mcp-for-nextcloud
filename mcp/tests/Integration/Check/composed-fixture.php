<?php
/*
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Tests\Integration\Support\McpClient;
use OCP\Server;

function confirmWorkflowStep(McpClient $client, array $step): array {
    check($step['state'] === 'awaiting_confirmation', 'The next workflow stage was unavailable.');
    $confirmation = array_intersect_key($step['plan'], ['operation_id' => true, 'plan_state' => true]);
    return readTool($client, $step['tool'], $step['arguments'] + $confirmation + ['confirm' => true]);
}

function verifyInvoiceWorkflow(McpClient $client, string $uid): void {
    $fixture = verifyEconomicDocuments($client, $uid);
    $scope = ['workspaceId' => $fixture['workspace']];
    $bytes = "%PDF-1.4\n% Synthetic compound invoice\n%%EOF\n";
    $args = [
        'upload' => ['path' => '/./compound-invoice.pdf', 'size' => strlen($bytes), 'sha256' => hash('sha256', $bytes),
            'request_id' => 'rehearsal-compound-invoice'],
        'intake' => $scope + [
            'direction' => 'expense', 'counterpartyPayeeId' => $fixture['counterpartyId'], 'payerId' => $uid,
            'requestKey' => 'rehearsal-compound-invoice', 'reference' => 'SYN-COMPOUND',
            'lines' => [['description' => 'Synthetic allocation', 'baseMinor' => 1300, 'taxMinor' => 0]],
            'linePosition' => 1, 'expenseWorkspaceId' => $fixture['workspace'], 'transactionId' => $fixture['transactionId'],
            'splitId' => $fixture['splitId'], 'splitAllocationId' => $fixture['unallocatedShareId'],
            'amountMinor' => 1100, 'allocationRequestKey' => 'rehearsal-compound-allocation',
        ],
    ];
    $tool = 'budgetcheck_plan_invoice_intake';
    $start = readTool($client, $tool, $args);
    check($start['stage'] === 'archive_original', 'Invoice workflow skipped archiving.');
    $upload = confirmWorkflowStep($client, $start['archive']);
    $transfer = ['upload_id' => $upload['uploadId']];
    $resume = $args + ['uploadId' => $upload['uploadId']];
    readTool($client, 'files_upload_chunk', $transfer + ['offset' => 0, 'content_base64' => base64_encode($bytes), 'confirm' => true]);
    $pending = readTool($client, $tool, $resume);
    check($pending['archive']['nextOffset'] === strlen($bytes) && $pending['stage'] === 'archive_original',
        'Invoice workflow could not resume the confirmed transfer at the correct offset.');
    $finished = readTool($client, 'files_upload_complete', $transfer + ['confirm' => true]);
    $next = readTool($client, $tool, $resume);
    check($next['stage'] === 'register_and_allocate' && $next['archive']['fileId'] === $finished['file']['fileId'],
        'Invoice workflow lost the original file identity before document registration.');
    $intake = confirmWorkflowStep($client, $next['intake']);
    $recovery = $resume + ['intakeOperationId' => $intake['operation']['operation_id']];
    $completed = readTool($client, $tool, $recovery);
    check($completed['stage'] === 'completed' && $completed['intake']['documentId'] === $intake['document']['id']
        && $completed['intake']['allocationId'] === $intake['allocationId']
        && $completed['intake']['fileId'] === $finished['file']['fileId']
        && readTool($client, $tool, $recovery) === $completed
        && count(readTool($client, 'budgetcheck_list_economic_documents', $scope)['items']) === 2,
        'Resuming the invoice repeated a completed step or lost its native IDs.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'files', 'read', false);
    check(!$client->tool($tool, $recovery)->ok(), 'Invoice recovery revealed the original after Files permission removal.');
    echo "Invoice workflow resumed an upload and returned the same original, invoice and allocation after confirmed effects.\n";
}

function verifyReminderWorkflow(McpClient $client, string $uid): void {
    $dav = Server::get(\OCA\DAV\CalDAV\CalDavBackend::class);
    $calendarId = (int)$dav->createCalendar('principals/users/' . $uid, 'compound-reminder', [
        '{DAV:}displayname' => 'Compound renewal rehearsal',
        '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set'
            => new \Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet(['VTODO']),
    ]);
    $scope = ['calendar' => '/remote.php/dav/calendars/' . $uid . '/compound-reminder/'];
    $tool = 'contractcheck_plan_contract_reminder';
    $start = readTool($client, $tool, $scope + ['draft' => [
        'title' => 'Compound rehearsal contract', 'type' => 'service', 'endDate' => '2028-08-31',
        'termKind' => 'auto_renew', 'renewalValue' => 1, 'renewalUnit' => 'years',
        'noticeValue' => 30, 'noticeUnit' => 'days', 'noticeAnchor' => 'contract_end',
    ]]);
    check($start['stage'] === 'create_contract_draft', 'Contract workflow skipped the draft review.');
    $draft = confirmWorkflowStep($client, $start['draft']);
    $resume = $scope + ['draftOperationId' => $draft['operation']['operation_id']];
    $activation = readTool($client, $tool, $resume);
    check($activation['stage'] === 'activate_contract' && $activation['contractId'] === $draft['contract']['id'],
        'Contract workflow could not resume the exact draft.');
    $active = confirmWorkflowStep($client, $activation['activation']);
    $reminder = readTool($client, $tool, $resume);
    check($reminder['stage'] === 'renewal_reminder' && $reminder['contractId'] === $active['contract']['id'],
        'Contract workflow skipped the current native deadline and calendar review.');
    $created = confirmWorkflowStep($client, $reminder['reminder']);
    $recovery = $resume + ['reminderOperationId' => $created['operation']['operation_id']];
    $completed = readTool($client, $tool, $recovery);
    check($completed['stage'] === 'completed' && $completed['reminder']['taskUid'] === $created['uid']
        && readTool($client, $tool, $recovery) === $completed
        && count($dav->getCalendarObjects($calendarId)) === 1,
        'Contract workflow repeated a completed stage or failed to verify the bound task.');
    $policy = Server::get(GrantPolicy::class);
    $policy->setGrant($uid, 'tasks', 'edit', false);
    check(!$client->tool($tool, $recovery)->ok(), 'Contract workflow exposed the reminder after Tasks permission removal.');
    echo "Contract workflow recovered the exact draft, active contract and bound Tasks reminder without duplicates.\n";
}
