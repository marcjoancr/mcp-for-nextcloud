<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

final class BudgetCheckExpenseSplits {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function read(array $arguments, string $uid): array {
        $this->access->workspace($arguments['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->expenseSplits()->readForTransaction($arguments['workspaceId'], $arguments['transactionId'], $uid));
    }

    public function splitSnapshot(array $arguments, string $uid, bool $lock): array {
        $this->authorizeSplit($arguments, $uid, []);
        $nativeArguments = self::classificationArguments($arguments, $uid);
        $preview = self::nativeResult(fn (): array => $this->native->expenseSplits()->previewClassification(...$nativeArguments));
        return ['target' => $preview, 'after' => ['allocations' => $preview['allocations']]];
    }

    public function classify(array $state, string $uid): array {
        $target = $state['target'];
        $arguments = self::classificationArguments($target, $uid);
        // Keep the original basis points or exact amount as the input for the native confirmation.
        $arguments[7] = array_map(static function (array $allocation) use ($target): array {
            $input = ['beneficiaryId' => $allocation['beneficiaryId'], 'kind' => $allocation['kind']];
            $quantity = $target['method'] === 'basis_points' ? 'basisPoints' : 'amountMinor';
            $input[$quantity] = $allocation[$quantity];
            if (isset($allocation['includedInExistingDebtId'])) {
                $input['includedInExistingDebtId'] = $allocation['includedInExistingDebtId'];
                $input['debtWorkspaceId'] = $allocation['debtWorkspaceId'];
            }
            return $input;
        }, $target['allocations']);
        return self::nativeResult(fn (): array => $this->native->expenseSplits()->classifyForWorkspace(...[...$arguments, $target['snapshotHash']]));
    }

    public function authorizeSplit(array $arguments, string $uid, array $refs): void {
        $this->access->managerWorkspace($arguments['workspaceId'], $uid);
        foreach (array_unique(array_column($arguments['allocations'], 'debtWorkspaceId')) as $debtWorkspaceId) {
            if ($debtWorkspaceId !== $arguments['workspaceId']) {
                $this->access->managerWorkspace($debtWorkspaceId, $uid);
            }
        }
        if ($refs === []) {
            return;
        }
        if (($refs['budgetcheck_workspace_id'] ?? null) !== $arguments['workspaceId']
            || ($refs['budgetcheck_transaction_id'] ?? null) !== $arguments['transactionId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $split = $this->read($arguments, $uid);
        if (!isset($split['splitId'], $refs['budgetcheck_split_id']) || $split['splitId'] !== $refs['budgetcheck_split_id']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function openingSnapshot(array $arguments, string $uid, bool $lock): array {
        $this->authorizeOpening($arguments, $uid, []);
        $native = $this->native->expenseSplits();
        $target = self::nativeResult(fn (): array => $native->previewOpeningBalance($arguments['workspaceId'], $arguments['debtId'], $uid));
        return ['target' => $target, 'after' => ['reason' => trim($arguments['reason'])]];
    }

    public function markOpening(array $state, string $uid): array {
        $target = $state['target'];
        return self::nativeResult(fn (): array => $this->native->expenseSplits()->markOpeningBalance(
            $target['workspaceId'], $target['debtId'], $uid, $state['after']['reason'], $target['snapshotHash'],
        ));
    }

    public function authorizeOpening(array $arguments, string $uid, array $refs): void {
        $this->access->managerWorkspace($arguments['workspaceId'], $uid);
        if ($refs !== []) {
            if (($refs['budgetcheck_workspace_id'] ?? null) !== $arguments['workspaceId']
                || ($refs['budgetcheck_native_debt_id'] ?? null) !== $arguments['debtId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            self::nativeResult(fn (): array => $this->native->expenseSplits()->previewOpeningBalance($arguments['workspaceId'], $arguments['debtId'], $uid));
        }
    }

    public static function splitReferences(array $result): array {
        return ['budgetcheck_workspace_id' => $result['workspaceId'], 'budgetcheck_transaction_id' => $result['transactionId'],
            'budgetcheck_split_id' => $result['splitId']];
    }

    public static function openingReferences(array $result): array {
        return ['budgetcheck_workspace_id' => $result['workspaceId'], 'budgetcheck_native_debt_id' => $result['debtId']];
    }

    /** @return array{int,int,string,int,string,string,string,array} */
    private static function classificationArguments(array $arguments, string $uid): array {
        return [$arguments['workspaceId'], $arguments['transactionId'], $uid,
            $arguments['transactionVersion'] ?? $arguments['version'], $arguments['payerId'], $arguments['scope'],
            $arguments['method'], $arguments['allocations']];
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
