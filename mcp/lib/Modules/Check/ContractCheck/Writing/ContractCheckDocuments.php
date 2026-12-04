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
