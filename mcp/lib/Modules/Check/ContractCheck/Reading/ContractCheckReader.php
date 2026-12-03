<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;

final class ContractCheckReader {
    public function __construct(
        private ContractCheckAccess $access,
        private ContractCheckNativeServices $native,
    ) {}

    public function list(array $arguments, string $uid): array {
        $this->access->requireAccess($uid);
        $limit = max(1, min(100, (int)($arguments['limit'] ?? 20)));
        $offset = max(0, min(10000, (int)($arguments['offset'] ?? 0)));
        $filters = array_intersect_key($arguments, array_flip(['type', 'partnerId']));
        $items = $this->native->contracts()->listForUser(
            $uid, $arguments['search'] ?? null, $arguments['status'] ?? null, $filters, $limit + 1, $offset,
        );
        $rows = $this->native->deadlines()->serializeMany(array_slice($items, 0, $limit), $uid);
        return [
            'items' => array_map(ContractCheckResult::contract(...), $rows),
            'limit' => $limit,
            'offset' => $offset,
            'nextOffset' => count($items) > $limit && $offset + $limit <= 10000 ? $offset + $limit : null,
        ];
    }

    public function read(int $id, string $uid): array {
        $this->access->requireAccess($uid);
        try {
            $contract = $this->native->contracts()->getForUser($id, $uid);
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            throw $failure;
        }
        return ['contract' => ContractCheckResult::contract($this->native->deadlines()->serialize($contract, $uid, false))];
    }
}
