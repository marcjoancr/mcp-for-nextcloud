<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ExpenseCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ExpenseCheck\Access\ExpenseCheckAccess;
use OCA\Mcp\Modules\Check\ExpenseCheck\Integration\ExpenseCheckNativeServices;

final class ExpenseCheckDrafts {
    public function __construct(
        private ExpenseCheckAccess $access,
        private ExpenseCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->assertAppAccess($uid);
        $title = trim($arguments['title']);
        if ($title === '') {
            throw new \InvalidArgumentException('Use a title for the expense draft.');
        }

        return ['after' => ['title' => $title, 'currency' => $arguments['currency'], 'ownerUid' => $uid]];
    }

    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        $claim = $this->native->lifecycle()->createDraft($uid, $after['title'], $after['currency']);
        return ['claim' => [
            'id' => $claim->getId(),
            'claimNumber' => $claim->getClaimNo(),
            'status' => $claim->getStatus(),
            'currency' => $claim->getCurrency(),
        ]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertAppAccess($uid);
        if (isset($privateRefs['expensecheck_claim_id'])) {
            $claim = $this->native->claims()->findByIdRaw($privateRefs['expensecheck_claim_id']);
            if ($claim === null || $claim->getUserId() !== $uid) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        $id = $result['claim']['id'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('ExpenseCheck did not return a valid claim ID.');
        }
        return ['expensecheck_claim_id' => $id];
    }
}
