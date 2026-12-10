<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Access;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

final class BudgetCheckDebtAccess {
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
    ) {}

    public function supportsNativeDebts(): bool {
        return $this->native->supportsInternalDebts();
    }

    public function nativeDebts(): object {
        if (!$this->supportsNativeDebts()) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $this->native->debts();
    }

    /** @return array{canManage:bool,id:int} */
    public function readWorkspace(int $id, string $uid): array {
        $workspace = $this->access->workspace($id, $uid);
        $canManage = $workspace['role'] === 'manager';
        if (!$canManage) {
            $native = $this->nativeDebts();
            if (!method_exists($native, 'supportsParticipantReads') || $native->supportsParticipantReads() !== true) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
        }
        return ['id' => $id, 'canManage' => $canManage];
    }

    /** @return array{id:int,name:string,key:string,currencyCode:string,currencyDecimals:int} */
    public function workspace(int $id, string $uid, bool $write = false): array {
        $workspace = $this->access->managerWorkspace($id, $uid);
        if ($write && (!$workspace['isActive'] || $workspace['isClosed'])) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        // Keep records belonging to a removed workspace out of subsequent imports that reuse its numeric ID.
        $key = hash('sha256', json_encode([$id, $workspace['createdBy'], $workspace['createdAt']], JSON_THROW_ON_ERROR));
        return [
            'id' => $id,
            'name' => $workspace['name'],
            'key' => $key,
            'currencyCode' => $workspace['currencyCode'],
            'currencyDecimals' => $workspace['currencyDecimals'],
        ];
    }
}
