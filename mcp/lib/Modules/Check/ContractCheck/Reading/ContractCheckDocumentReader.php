<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Reading;

use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckFiles;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;

final class ContractCheckDocumentReader {
    public function __construct(private ContractCheckReader $contracts, private ContractCheckFiles $files, private ContractCheckNativeServices $native) {}

    public function list(int $contractId, string $uid): array {
        $contract = $this->contracts->read($contractId, $uid)['contract'];
        $this->files->assertScopeReadable();
        $items = [];
        foreach ($this->native->documentMapper()->findByContract($contractId) as $document) {
            $row = $document->toArray();
            $file = $this->files->findReadable($uid, (int)$row['fileId']);
            if ($file === null) { continue; }
            $items[] = ['id' => (int)$row['id'], 'contractId' => $contractId, 'fileId' => (int)$row['fileId'],
                'kind' => (string)$row['kind'], 'name' => $file['name'], 'path' => $file['path']];
        }
        return ['contract' => ['id' => $contractId, 'title' => $contract['title']], 'items' => $items];
    }
}
