<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reimbursements;

use Closure;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\ExpenseCheck\Reading\SettledReimbursements;

final class BudgetCheckReimbursementLinks {
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private SettledReimbursements $settlements,
    ) {}

    public function read(array $args, string $uid): array {
        $this->settlements->requireFinance($uid);
        $this->access->workspace($args['workspaceId'], $uid);
        $state = $this->currentLink($args, $uid);
        $link = $state['link'];
        if ($link === null) {
            return ['link' => null, 'status' => 'unlinked'];
        }
        $proof = $this->settlements->find($link['claimId'], $uid);
        $status = match (true) {
            $proof === null || $proof['batchId'] !== $link['batchId'] || $proof['settlementRowId'] !== $link['settlementRowId']
                || $proof['amountMinor'] !== $link['amountMinor'] || $proof['currencyCode'] !== $link['currencyCode'] => 'settlement_changed',
            !$state['movementMatches'] => 'movement_changed',
            default => 'matched',
        };
        return ['link' => $link, 'status' => $status];
    }

    public function snapshot(array $args, string $uid, bool $lock): array {
        $this->authorize($args, $uid, []);
        if ($lock) {
            self::nativeCall(fn () => $this->native->reimbursementLinks()->lockWorkspace($args['workspaceId'], $uid));
        }
        $settlement = $this->settlements->find($args['claimId'], $uid);
        if ($settlement === null) {
            throw new BeforeEffectFailure('Choose an accessible settled ExpenseCheck claim with a positive reimbursable amount.');
        }
        $preview = self::nativeCall(fn () => $this->native->reimbursementLinks()->preview($args['workspaceId'], $args['transactionId'], $settlement, $uid));
        return ['workspaceId' => $args['workspaceId'], 'settlement' => $settlement] + $preview;
    }

    public function apply(array $state, string $uid): array {
        $link = self::nativeCall(fn () => $this->native->reimbursementLinks()->link(
            $state['workspaceId'], $state['movement']['transactionId'], $state['settlement'], $uid,
        ));
        return ['link' => $link];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        $this->settlements->requireFinance($uid);
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        if (isset($refs['budgetcheck_reimbursement_link_id'])) {
            $link = $this->currentLink($args, $uid)['link'];
            if ($link === null || $link['id'] !== $refs['budgetcheck_reimbursement_link_id'] || $link['claimId'] !== $args['claimId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public static function references(array $result): array {
        return ['budgetcheck_reimbursement_link_id' => $result['link']['id']];
    }

    private function currentLink(array $args, string $uid): array {
        return self::nativeCall(fn (): array => $this->native->reimbursementLinks()->read($args['workspaceId'], $args['transactionId'], $uid));
    }

    private static function nativeCall(Closure $operation): mixed {
        try {
            return $operation();
        } catch (\InvalidArgumentException $failure) {
            throw new BeforeEffectFailure($failure->getMessage());
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                throw new BeforeEffectFailure('The reimbursement or movement is already linked.');
            }
            throw $failure;
        }
    }
}
