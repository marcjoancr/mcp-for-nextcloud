<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Workflows;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Tools\IntakeEconomicDocumentWithExpenseSplit;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;
use OCA\Mcp\Modules\Check\Workflows\WorkflowSteps;
use OCA\Mcp\Modules\Files\Tools\InitUploadTransfer;
use OCA\Mcp\Platform\FileAccess\Paths\PathGuard;

final class InvoiceIntakeWorkflow {
    public function __construct(private CheckSourceReader $source, private WorkflowSteps $steps) {}

    public function plan(array $args, string $uid): array {
        $intake = $args['intake'];
        $scope = ['workspaceId' => $intake['workspaceId']];
        $expense = ['workspaceId' => $intake['expenseWorkspaceId']];
        $documentWorkspace = $this->source->read('budgetcheck_read_workspace', $scope, $uid)['workspace'] ?? null;
        $expenseWorkspace = $this->source->read('budgetcheck_read_workspace', $expense, $uid)['workspace'] ?? null;
        if (($documentWorkspace['role'] ?? null) !== 'manager' || ($expenseWorkspace['role'] ?? null) !== 'manager'
            || !$this->source->allows($uid, IntakeEconomicDocumentWithExpenseSplit::definition()->name)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        if (isset($args['intakeOperationId'])) {
            return $this->resumeIntake($args['intakeOperationId'], $intake, $uid);
        }
        $split = $this->source->read('budgetcheck_read_expense_split', $expense + ['transactionId' => $intake['transactionId']], $uid);
        if (($split['splitId'] ?? null) !== $intake['splitId']
            || !in_array($intake['splitAllocationId'], array_column($split['allocations'] ?? [], 'id'), true)
            || $intake['linePosition'] > count($intake['lines'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $metadata = $args['upload'];
        if (!isset($args['uploadId'])) {
            return ['stage' => 'archive_original', 'archive' => $this->steps->preview(InitUploadTransfer::definition(), $metadata, $uid)];
        }

        $transfer = $this->source->read('files_upload_status', ['upload_id' => $args['uploadId']], $uid);
        if ($transfer === null || !isset($transfer['sha256'])
            || !hash_equals(strtolower($metadata['sha256']), $transfer['sha256'])
            || $transfer['size'] !== $metadata['size']
            || $transfer['path'] !== PathGuard::normalize($metadata['path'], 'upload.path')) {
            return ['stage' => 'archive_original', 'archive' => ['state' => 'unavailable']];
        }
        if ($transfer['status'] !== 'completed') {
            return ['stage' => 'archive_original', 'archive' => $transfer];
        }
        $original = $transfer['file'];
        return [
            'stage' => 'register_and_allocate',
            'archive' => ['state' => 'completed', 'fileId' => $original['fileId'], 'uploadId' => $transfer['uploadId']],
            'intake' => $this->steps->preview(IntakeEconomicDocumentWithExpenseSplit::definition(), $intake + [
                'sourceFileId' => $original['fileId'],
                'expectedSourceFileEtag' => $original['etag'],
            ], $uid),
        ];
    }

    private function resumeIntake(string $id, array $intake, string $uid): array {
        $result = $this->steps->localReceipt(IntakeEconomicDocumentWithExpenseSplit::definition()->name, $id, $uid);
        if ($result['state'] !== 'applied') {
            return ['stage' => 'register_and_allocate', 'intake' => $result];
        }
        $refs = $result['privateReferences'];
        if (($refs['budgetcheck_workspace_id'] ?? null) !== $intake['workspaceId']
            || ($refs['budgetcheck_expense_workspace_id'] ?? null) !== $intake['expenseWorkspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $document = $this->source->read('budgetcheck_read_economic_document', [
            'workspaceId' => $intake['workspaceId'], 'documentId' => $refs['budgetcheck_document_id'],
            'includeSourceFile' => true,
        ], $uid)['document'] ?? null;
        if ($document === null || $document['requestKey'] !== $intake['requestKey']
            || !is_int($document['sourceFile']['fileId'] ?? null)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        foreach ($document['expenseReferences'] as $allocation) {
            if ($allocation['id'] === $refs['budgetcheck_allocation_id']
                && $allocation['transactionId'] === $intake['transactionId']
                && $allocation['splitId'] === $intake['splitId']
                && $allocation['splitAllocationId'] === $intake['splitAllocationId']) {
                return ['stage' => 'completed', 'intake' => [
                    'state' => 'applied', 'documentId' => $document['id'], 'allocationId' => $allocation['id'],
                    'fileId' => $document['sourceFile']['fileId'],
                ]];
            }
        }
        throw new ToolFailure(ToolFailure::NOT_FOUND);
    }
}
