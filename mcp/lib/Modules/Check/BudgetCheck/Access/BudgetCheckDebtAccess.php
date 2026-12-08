<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Access;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IUserManager;

final class BudgetCheckDebtAccess {
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private IUserManager $users,
    ) {}

    /** @return array{id: int, name: string, key: string, currency: string, decimals: int} */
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
            'currency' => $workspace['currencyCode'],
            'decimals' => $workspace['currencyDecimals'],
        ];
    }

    public function requireParticipants(int $workspaceId, string $debtor, string $creditor): void {
        if ($debtor === $creditor) {
            throw new \InvalidArgumentException('Choose two different members of the workspace.');
        }
        $access = $this->native->access();
        foreach ([$debtor, $creditor] as $uid) {
            // Check the workspace first. Never disclose whether an out-of-scope account exists.
            if ($access->role($workspaceId, $uid) === null || !$access->canUseApp($uid)) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $user = $this->users->get($uid);
            if ($user === null || !$user->isEnabled() || $user->getUID() !== $uid) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }
}
