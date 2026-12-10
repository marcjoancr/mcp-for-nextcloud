<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckFiles;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;

final class ContractCheckDocuments {
    public function __construct(private ContractCheckAccess $access, private ContractCheckFiles $files, private ContractCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $contract = $this->editableContract($arguments['contractId'], $uid);
        $file = $this->files->requireReadable($uid, $arguments['fileId']);
        return ['target' => ['contractId' => (int)$contract->getId(), 'title' => (string)$contract->getTitle()],
            'after' => ['fileId' => $arguments['fileId'], 'name' => $file['name'] ?? '', 'path' => $file['path'] ?? '', 'kind' => $arguments['kind']]];
    }

    public function apply(array $state, string $uid): array {
        $doc = $this->native->documents()->link($state['target']['contractId'], $state['after']['fileId'], $state['after']['kind'], $uid);
        $row = $doc->toArray();
        return ['document' => ['id' => (int)$row['id'], 'contractId' => (int)$row['contractId'], 'fileId' => (int)$row['fileId'], 'kind' => (string)$row['kind']]];
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $contractId = $refs['contractcheck_contract_id'] ?? $arguments['contractId'];
        $fileId = $refs['contractcheck_file_id'] ?? $arguments['fileId'];
        $this->editableContract($contractId, $uid);
        $this->files->requireReadable($uid, $fileId);
    }

    public function references(array $result): array {
        $doc = $result['document'] ?? [];
        if (!is_int($doc['contractId'] ?? null) || $doc['contractId'] < 1 || !is_int($doc['fileId'] ?? null) || $doc['fileId'] < 1) {
            throw new \LogicException('ContractCheck returned invalid document references.');
        }
        return ['contractcheck_contract_id' => $doc['contractId'], 'contractcheck_file_id' => $doc['fileId']];
    }

    public function unlinkSnapshot(array $arguments, string $uid, bool $lock): array {
        $contract = $this->editableContract($arguments['contractId'], $uid);
        $doc = $this->linkedDocument($arguments['contractId'], $arguments['documentId']);
        $file = $this->files->requireReadable($uid, $doc['fileId']);
        return [
            'target' => ['contractId' => $arguments['contractId'], 'title' => (string)$contract->getTitle()],
            'before' => $doc + ['name' => $file['name'] ?? ''],
            'after' => ['linked' => false],
        ];
    }

    public function unlink(array $state, string $uid): array {
        $doc = $state['before'];
        $this->native->documents()->unlink($doc['contractId'], $doc['id'], $uid);
        return ['document' => array_intersect_key($doc, array_fill_keys(['id', 'contractId', 'fileId'], true)), 'linked' => false];
    }

    public function authorizeUnlink(array $arguments, string $uid, array $refs): void {
        if (($refs['contractcheck_contract_id'] ?? $arguments['contractId']) !== $arguments['contractId']
            || ($refs['contractcheck_document_id'] ?? $arguments['documentId']) !== $arguments['documentId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->editableContract($arguments['contractId'], $uid);
        $this->files->assertScopeReadable();
        if (isset($refs['contractcheck_file_id'])) {
            $this->files->requireReadable($uid, $refs['contractcheck_file_id']);
        }
    }

    public function unlinkReferences(array $result): array {
        return $this->references($result) + ['contractcheck_document_id' => $result['document']['id']];
    }

    private function linkedDocument(int $contractId, int $documentId): array {
        try {
            $row = $this->native->documentMapper()->find($documentId)->toArray();
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        if ((int)$row['contractId'] !== $contractId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return ['id' => (int)$row['id'], 'contractId' => $contractId, 'fileId' => (int)$row['fileId'], 'kind' => (string)$row['kind']];
    }

    private function editableContract(int $id, string $uid): object {
        $this->access->requireManager($uid);
        try { $contract = $this->native->contracts()->getForUser($id, $uid); }
        catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
            throw $failure;
        }
        if (!$this->native->access()->canEditContract($contract, $uid)) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        return $contract;
    }

}
