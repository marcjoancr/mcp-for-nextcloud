<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Documents;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\Receipts\BudgetCheckReceiptFiles;
use OCP\IDBConnection;

final class BudgetCheckEconomicDocuments {
    /** @param Closure(array,string):bool $grant */
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private BudgetCheckReceiptFiles $files,
        private IDBConnection $db,
        private Closure $grant,
    ) {}

    public function list(array $args, string $uid): array {
        $this->access->workspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->economicDocuments()->listDocuments(
            $args['workspaceId'], $uid, $args['afterId'] ?? 0, $args['limit'] ?? 50,
        ));
    }

    public function read(array $args, string $uid): array {
        $doc = $this->document($args['workspaceId'], $args['documentId'], $uid);
        $nativeFileId = $doc['sourceFile']['id'] ?? $doc['sourceFile']['fileId'] ?? null;
        $doc = self::omitSource($doc);
        if (($args['includeSourceFile'] ?? false) === true) {
            $this->requireFilesGrant('budgetcheck_read_economic_document', 'read', $uid);
            if ($nativeFileId !== null) {
                $this->files->refreshScope();
                $doc['sourceFile'] = $this->files->find($uid, $nativeFileId);
            }
        }
        $result = ['document' => $doc];
        if (isset($args['paymentsAfterId']) || isset($args['paymentsLimit'])) {
            $result['paymentsPage'] = $this->paymentsPage(
                $args['workspaceId'], $args['documentId'], $uid, $args['paymentsAfterId'] ?? 0, $args['paymentsLimit'] ?? 50,
            );
        }
        return $result;
    }

    public function createSnapshot(array $args, string $uid, bool $lock): array {
        $this->assertCreationFile($args, $uid);
        $this->checkWorkspace($args['workspaceId'], $uid, $lock);
        $payload = self::creationPayload($args);
        return [
            'workspaceId' => $args['workspaceId'], 'payload' => $payload, 'duplicateDocumentId' => $args['duplicateDocumentId'] ?? null,
            'duplicateReason' => $args['duplicateReason'] ?? null, 'preview' => self::nativeResult(
                fn (): array => $this->native->economicDocuments()->previewDocument($args['workspaceId'], $uid, $payload),
            ),
        ];
    }

    public function create(array $state, string $uid): array {
        $this->assertCreationFile($state['payload'], $uid);
        $doc = self::nativeResult(fn (): array => $this->native->economicDocuments()->confirmDocument(
            $state['workspaceId'], $uid, $state['payload'], $state['preview']['previewHash'],
            $state['duplicateDocumentId'], $state['duplicateReason'],
        ));
        return ['document' => self::omitSource($doc)];
    }

    /** Reviewed document + one exact submitted line to an already-booked expense share. */
    public function intakeAllocationSnapshot(array $args, string $uid, bool $lock): array {
        if ($this->native->economicDocumentIntakeAllocationStatus() !== 'available') {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $sourceFile = $this->assertCreationFile($args, $uid, 'budgetcheck_intake_economic_document_with_expense_split', (string)$args['expectedSourceFileEtag']);
        if ($sourceFile === null) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $workspaceIds = array_values(array_unique([$args['workspaceId'], $args['expenseWorkspaceId']]));
        sort($workspaceIds, SORT_NUMERIC);
        foreach ($workspaceIds as $id) {
            $this->access->managerWorkspace($id, $uid);
        }
        if ($lock) {
            foreach ($workspaceIds as $id) {
                $this->checkWorkspace($id, $uid, true);
            }
        }
        $payload = self::creationPayload($args);
        $allocation = [
            'linePosition' => $args['linePosition'],
            'expenseWorkspaceId' => $args['expenseWorkspaceId'],
            'transactionId' => $args['transactionId'],
            'splitId' => $args['splitId'],
            'splitAllocationId' => $args['splitAllocationId'],
            'amountMinor' => $args['amountMinor'],
            'requestKey' => $args['allocationRequestKey'],
        ];
        $preview = self::nativeResult(fn (): array => $this->native->economicDocuments()->previewDocumentIntakeWithAllocation(
            $args['workspaceId'], $uid, $payload, $args['duplicateDocumentId'] ?? null, $args['duplicateReason'] ?? null,
            $allocation, (string)$args['expectedSourceFileEtag'],
        ));
        return [
            'workspaceId' => $args['workspaceId'],
            'payload' => $payload,
            'duplicateDocumentId' => $args['duplicateDocumentId'] ?? null,
            'duplicateReason' => $args['duplicateReason'] ?? null,
            'allocationIntent' => $allocation,
            'sourceFile' => ['id' => (int)$sourceFile['fileId'], 'name' => (string)$sourceFile['name'],
                'etag' => (string)$sourceFile['etag']],
            'expectedSourceFileEtag' => (string)$args['expectedSourceFileEtag'],
            'preview' => $preview,
        ];
    }

    public function intakeAllocation(array $state, string $uid): array {
        if ($this->native->economicDocumentIntakeAllocationStatus() !== 'available') {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->assertCreationFile($state['payload'], $uid, 'budgetcheck_intake_economic_document_with_expense_split', (string)$state['expectedSourceFileEtag']);
        $result = self::nativeResult(fn (): array => $this->native->economicDocuments()->confirmDocumentIntakeWithAllocation(
            $state['workspaceId'], $uid, $state['payload'], $state['duplicateDocumentId'], $state['duplicateReason'],
            $state['allocationIntent'], (string)$state['expectedSourceFileEtag'], $state['preview']['previewHash'],
        ));
        $result['document'] = self::omitSource($result['document']);
        return $result;
    }

    public function authorizeIntakeAllocation(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace((int)$args['workspaceId'], $uid, $refs);
        $this->assertCreationFile($args, $uid, 'budgetcheck_intake_economic_document_with_expense_split', (string)$args['expectedSourceFileEtag']);
        $expenseWorkspaceId = (int)($refs['budgetcheck_expense_workspace_id'] ?? $args['expenseWorkspaceId']);
        if ($expenseWorkspaceId !== (int)$args['expenseWorkspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($expenseWorkspaceId, $uid);
        $documentId = (int)($refs['budgetcheck_document_id'] ?? 0);
        if ($documentId < 1) { return; }
        if (($refs['budgetcheck_allocation_id'] ?? 0) < 1) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        $document = $this->document((int)$args['workspaceId'], $documentId, $uid);
        $allocationId = (int)($refs['budgetcheck_allocation_id'] ?? 0);
        $lineId = null;
        foreach ($document['lines'] ?? [] as $line) {
            if ((int)($line['position'] ?? 0) === (int)$args['linePosition']) {
                $lineId = (int)$line['id'];
                break;
            }
        }
        $matches = array_filter($document['expenseReferences'] ?? [], static fn (array $ref): bool =>
            (int)($ref['id'] ?? 0) === $allocationId
            && (int)($ref['lineId'] ?? 0) === (int)$lineId
            && (int)($ref['expenseWorkspaceId'] ?? 0) === $expenseWorkspaceId
            && (int)($ref['transactionId'] ?? 0) === (int)$args['transactionId']
            && (int)($ref['splitId'] ?? 0) === (int)$args['splitId']
            && (int)($ref['splitAllocationId'] ?? 0) === (int)$args['splitAllocationId']
            && (int)($ref['amountMinor'] ?? 0) === (int)$args['amountMinor']);
        if ($matches === []) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
    }

    public static function intakeAllocationReferences(array $result): array {
        return self::documentReferences($result) + [
            'budgetcheck_allocation_id' => (int)$result['allocationId'],
            'budgetcheck_expense_workspace_id' => (int)$result['expenseWorkspaceId'],
        ];
    }

    public function paymentSnapshot(array $args, string $uid, bool $lock): array {
        $this->checkWorkspace($args['workspaceId'], $uid, $lock);
        $payload = array_intersect_key($args, EconomicDocumentSchema::PAYMENT);
        return ['arguments' => $payload, 'preview' => self::nativeResult(fn (): array => $this->native->economicDocuments()->previewPayment(
            $args['workspaceId'], $args['documentId'], $uid, ...self::paymentArguments($payload),
        ))];
    }

    public function pay(array $state, string $uid): array {
        $args = $state['arguments'];
        $doc = self::nativeResult(fn (): array => $this->native->economicDocuments()->recordPayment(
            $args['workspaceId'], $args['documentId'], $uid, ...[...self::paymentArguments($args), $state['preview']['previewHash']],
        ));
        return ['document' => self::omitSource($doc), 'paymentId' => $doc['recordedPaymentId']];
    }

    public function voidPaymentSnapshot(array $args, string $uid, bool $lock): array {
        $workspaceId = $args['workspaceId'];
        $documentId = $args['documentId'];
        $this->checkWorkspace($workspaceId, $uid, $lock);
        $payment = $this->payment($workspaceId, $documentId, $args['paymentId'], $uid);
        if ($payment['status'] !== 'recorded') {
            throw new ToolFailure('This documentary payment has already been voided.');
        }
        $document = $this->document($workspaceId, $documentId, $uid);
        return [
            'workspaceId' => $workspaceId,
            'documentId' => $documentId,
            'payment' => $payment,
            'reason' => $args['reason'],
            'currencyCode' => $document['currencyCode'],
            'outstandingBeforeMinor' => $document['outstandingMinor'],
            'outstandingAfterMinor' => $document['outstandingMinor'] + $payment['amountMinor'],
        ];
    }

    public function voidPayment(array $state, string $uid): array {
        $paymentId = $state['payment']['id'];
        $doc = self::nativeResult(fn (): array => $this->native->economicDocuments()->voidPayment(
            $state['workspaceId'], $state['documentId'], $paymentId, $uid, $state['reason'],
        ));
        return ['document' => self::omitSource($doc), 'paymentId' => $paymentId];
    }

    public function authorizePayment(array $args, string $uid, array $refs): void {
        $this->authorizeDocument($args, $uid, $refs);
        if (($refs['budgetcheck_payment_id'] ?? $args['paymentId']) !== $args['paymentId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->payment($args['workspaceId'], $args['documentId'], $args['paymentId'], $uid);
    }

    public function allocationSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        $this->access->managerWorkspace($args['expenseWorkspaceId'], $uid);
        if ($lock) {
            $ids = array_values(array_unique([$args['workspaceId'], $args['expenseWorkspaceId']]));
            sort($ids, SORT_NUMERIC);
            foreach ($ids as $id) {
                $this->checkWorkspace($id, $uid, true);
            }
        }
        $payload = array_intersect_key($args, EconomicDocumentSchema::ALLOCATION);
        return ['arguments' => $payload, 'preview' => self::nativeResult(fn (): array => $this->native->economicDocuments()->previewAllocation(
            $args['workspaceId'], $args['documentId'], $uid, $payload,
        ))];
    }

    public function allocate(array $state, string $uid): array {
        $a = $state['arguments'];
        return self::nativeResult(fn (): array => $this->native->economicDocuments()->allocateLineToExpenseSplit(
            $a['workspaceId'], $a['documentId'], $a['lineId'], $uid, $a['expenseWorkspaceId'], $a['transactionId'],
            $a['splitId'], $a['splitAllocationId'], $a['amountMinor'], $a['requestKey'], $state['preview']['previewHash'],
        ));
    }

    public function authorizeCreation(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace($args['workspaceId'], $uid, $refs);
        $this->assertCreationFile($args, $uid);
        if (isset($refs['budgetcheck_document_id'])) {
            $this->document($args['workspaceId'], $refs['budgetcheck_document_id'], $uid);
        }
    }

    public function authorizeDocument(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace($args['workspaceId'], $uid, $refs);
        if (($refs['budgetcheck_document_id'] ?? $args['documentId']) !== $args['documentId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->document($args['workspaceId'], $args['documentId'], $uid);
    }

    public function authorizeAllocation(array $args, string $uid, array $refs): void {
        $this->authorizeDocument($args, $uid, $refs);
        $this->access->managerWorkspace($args['expenseWorkspaceId'], $uid);
        if (($refs['budgetcheck_expense_workspace_id'] ?? $args['expenseWorkspaceId']) !== $args['expenseWorkspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public static function documentReferences(array $result): array {
        return ['budgetcheck_workspace_id' => $result['document']['workspaceId'], 'budgetcheck_document_id' => $result['document']['id']];
    }

    public static function paymentReferences(array $result): array {
        return self::documentReferences($result) + ['budgetcheck_payment_id' => $result['paymentId']];
    }

    public static function allocationReferences(array $result): array {
        return [
            'budgetcheck_workspace_id' => $result['workspaceId'], 'budgetcheck_document_id' => $result['documentId'],
            'budgetcheck_allocation_id' => $result['allocationId'], 'budgetcheck_expense_workspace_id' => $result['expenseWorkspaceId'],
        ];
    }

    private function document(int $workspaceId, int $documentId, string $uid): array {
        $this->access->workspace($workspaceId, $uid);
        return self::nativeResult(fn (): array => $this->native->economicDocuments()->readDocument($workspaceId, $documentId, $uid));
    }

    private function payment(int $workspaceId, int $documentId, int $paymentId, string $uid): array {
        $row = $this->paymentsPage($workspaceId, $documentId, $uid, $paymentId - 1, 1)['items'][0] ?? null;
        if (($row['id'] ?? null) !== $paymentId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $row;
    }

    private function paymentsPage(int $workspaceId, int $documentId, string $uid, int $afterId, int $limit): array {
        return self::nativeResult(fn (): array => $this->native->economicDocuments()->listPayments(
            $workspaceId, $documentId, $uid, $afterId, $limit,
        ));
    }

    private function assertCreationFile(array $args, string $uid, string $toolName = 'budgetcheck_create_economic_document', ?string $expectedEtag = null): ?array {
        if (isset($args['sourceFileId'])) {
            $this->requireFilesGrant($toolName, 'create', $uid);
            $this->files->refreshScope();
            $file = $this->files->find($uid, $args['sourceFileId']);
            if ($file === null) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if ($expectedEtag !== null && ($expectedEtag === '' || !hash_equals($expectedEtag, (string)($file['etag'] ?? '')))) {
                throw new ToolFailure('The original Files file changed; review the intake again.');
            }
            return ['fileId' => (int)$file['fileId'], 'name' => (string)$file['name'], 'etag' => (string)($file['etag'] ?? '')];
        }
        return null;
    }

    private function requireFilesGrant(string $name, string $operation, string $uid): void {
        if (!($this->grant)([
            'name' => $name, 'module' => 'budgetcheck', 'app' => 'budgetcheck', 'operation' => $operation,
            'grantAllOf' => ['files' => ['read']],
        ], $uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    private function authorizeWorkspace(int $workspaceId, string $uid, array $refs): void {
        if (($refs['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
    }

    private function checkWorkspace(int $workspaceId, string $uid, bool $lock): void {
        if ($lock) {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($this->db, $workspaceId);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
    }

    private static function creationPayload(array $args): array {
        return array_diff_key(array_intersect_key($args, EconomicDocumentSchema::CREATE), array_fill_keys([
            'workspaceId', 'duplicateDocumentId', 'duplicateReason',
        ], true));
    }

    /** @return array{int,?string,string,?string,?int} */
    private static function paymentArguments(array $args): array {
        return [$args['amountMinor'], $args['paidOn'] ?? null, $args['requestKey'], $args['payerId'] ?? null, $args['treasuryEventId'] ?? null];
    }

    private static function omitSource(array $doc): array {
        unset($doc['sourceFile'], $doc['sourceFileId']);
        return $doc;
    }

    /** @param Closure():array $effect */
    private static function nativeResult(Closure $effect): array {
        try {
            return $effect();
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                throw new ToolFailure($failure->getMessage());
            }
            throw $failure;
        }
    }
}
