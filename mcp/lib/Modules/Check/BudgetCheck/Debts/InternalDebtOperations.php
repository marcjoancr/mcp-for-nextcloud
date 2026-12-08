<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
* SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Debts;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckDebtAccess;
use OCP\IDBConnection;

final class InternalDebtOperations {
    private Closure $workspaceLock;

    /** @param null|Closure(IDBConnection, int):void $workspaceLock */
    public function __construct(
        private BudgetCheckDebtAccess $access,
        private InternalDebtStore $store,
        private IDBConnection $db,
        ?Closure $workspaceLock = null,
    ) {
        $this->workspaceLock = $workspaceLock ?? static function (IDBConnection $db, int $workspaceId): void {
            $rowLock = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $rowLock::acquire($db, $workspaceId);
        };
    }

    public function list(array $arguments, string $uid): array {
        $workspace = $this->access->workspace($arguments['workspaceId'], $uid);
        [$debts, $next] = $this->store->page($workspace['id'], $workspace['key'], $arguments['status'] ?? null,
            $arguments['afterId'] ?? 0, $arguments['limit'] ?? 30);
        return ['debts' => $debts, 'nextAfterId' => $next];
    }

    public function read(array $arguments, string $uid): array {
        $workspace = $this->access->workspace($arguments['workspaceId'], $uid);
        $debt = $this->store->get($workspace['id'], $workspace['key'], $arguments['debtId']);
        [$settlements, $next] = $this->store->settlements($debt['id'], $arguments['afterId'] ?? 0, $arguments['limit'] ?? 30);
        return ['debt' => $debt, 'settlements' => $settlements, 'nextAfterId' => $next];
    }

    public function createSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $this->access->requireParticipants($workspace['id'], $arguments['debtorId'], $arguments['creditorId']);
        return ['target' => $workspace, 'after' => [
            'title' => self::text($arguments['title']),
            'debtorId' => $arguments['debtorId'],
            'creditorId' => $arguments['creditorId'],
            'amountMinor' => $arguments['amountMinor'],
            'incurredOn' => self::date($arguments['incurredOn']),
        ]];
    }

    public function create(array $state, string $uid): array {
        return ['debt' => $this->store->create($state['target'], $state['after'], $uid)];
    }

    public function settlementSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $debt = $this->store->get($workspace['id'], $workspace['key'], $arguments['debtId']);
        $paidOn = self::date($arguments['paidOn']);
        $after = self::balance($debt)->settle($arguments['amountMinor'], $paidOn);
        return ['target' => $workspace, 'before' => $debt, 'after' => [
            'paidOn' => $paidOn,
            'amountMinor' => $arguments['amountMinor'],
            'settledMinor' => $after->settledMinor,
            'outstandingMinor' => $after->outstandingMinor(),
        ]];
    }

    public function settle(array $state, string $uid): array {
        $debt = $state['before'];
        $payment = $this->store->settle($debt, $state['after']['settledMinor'], $state['after'], $uid);
        return ['debt' => $this->store->get($state['target']['id'], $state['target']['key'], $debt['id']), 'settlement' => $payment];
    }

    public function reversalSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $debt = $this->store->get($workspace['id'], $workspace['key'], $arguments['debtId']);
        $payment = $this->store->settlement($debt['id'], $arguments['settlementId']);
        $settledMinor = $debt['settledMinor'] - $payment['amountMinor'];
        if ($settledMinor < 0) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $after = new InternalDebt($debt['amountMinor'], $settledMinor, $debt['incurredOn'], $debt['status'] === 'cancelled');
        return ['target' => $workspace, 'before' => $debt, 'settlement' => $payment, 'after' => [
            'reason' => self::text($arguments['reason']), 'settledMinor' => $settledMinor,
            'outstandingMinor' => $after->outstandingMinor(), 'status' => $after->status(),
        ]];
    }

    public function reverse(array $state, string $uid): array {
        $reversal = $this->store->reverse($state['before'], $state['settlement'], $state['after']['settledMinor'], $state['after']['reason'], $uid);
        return ['debt' => $this->store->get($state['target']['id'], $state['target']['key'], $state['before']['id']), 'reversal' => $reversal];
    }

    public function cancellationSnapshot(array $arguments, string $uid, bool $lock): array {
        $workspace = $this->writeWorkspace($arguments['workspaceId'], $uid, $lock);
        $debt = $this->store->get($workspace['id'], $workspace['key'], $arguments['debtId']);
        $after = self::balance($debt)->cancel();
        return ['target' => $workspace, 'before' => $debt, 'after' => [
            'reason' => self::text($arguments['reason']),
            'status' => $after->status(),
            'outstandingMinor' => $after->outstandingMinor(),
        ]];
    }

    public function cancel(array $state, string $uid): array {
        $this->store->cancel($state['before'], $state['after']['reason'], $uid);
        return ['debt' => $this->store->get($state['target']['id'], $state['target']['key'], $state['before']['id'])];
    }

    public function authorize(array $arguments, string $uid, array $references): void {
        $workspace = $this->access->workspace($arguments['workspaceId'], $uid);
        if (isset($references['budgetcheck_debt_id']) || isset($arguments['debtId'])) {
            $this->store->get($workspace['id'], $workspace['key'], $references['budgetcheck_debt_id'] ?? $arguments['debtId']);
        }
    }

    public static function references(array $result): array {
        return ['budgetcheck_debt_id' => $result['debt']['id']];
    }

    private function writeWorkspace(int $id, string $uid, bool $lock): array {
        $workspace = $this->access->workspace($id, $uid, true);
        if (!$lock) {
            return $workspace;
        }
        try {
            // The pinned service takes the same lock as BudgetCheck when closing a workspace.
            ($this->workspaceLock)($this->db, $id);
        } catch (\InvalidArgumentException) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $this->access->workspace($id, $uid, true);
    }

    private static function balance(array $debt): InternalDebt {
        return new InternalDebt($debt['amountMinor'], $debt['settledMinor'], $debt['incurredOn'], $debt['status'] === 'cancelled');
    }

    private static function date(string $value): string {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 1) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM-DD date.');
        }
        return $value;
    }

    private static function text(string $value): string {
        $value = trim($value);
        if (preg_match('/\S/u', $value) !== 1 || preg_match('/[\p{Cc}\p{Cf}]/u', $value) === 1) {
            throw new \InvalidArgumentException('Use non-empty text without control characters.');
        }
        return $value;
    }
}
