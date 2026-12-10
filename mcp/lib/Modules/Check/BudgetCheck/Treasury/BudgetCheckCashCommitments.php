<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Treasury;

use Closure;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;

final class BudgetCheckCashCommitments {
    public function __construct(private BudgetCheckAccess $access, private BudgetCheckNativeServices $native) {}

    public function list(array $args, string $uid): array {
        $this->access->workspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->listForWorkspace(
            $args['workspaceId'], $uid, $args['afterId'] ?? 0, $args['limit'] ?? 50,
        ));
    }

    public function read(array $args, string $uid): array {
        $this->access->workspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->readForWorkspace(
            $args['workspaceId'], $args['commitmentId'], $uid,
        ));
    }

    public function createSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->previewForWorkspace($args['workspaceId'], $uid, $args));
    }

    public function createApply(array $state, string $uid): array {
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->confirmForWorkspace(
            $state['workspaceId'], $uid, $state['intent'], $state['previewHash'],
        ));
    }

    public function resolveSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->previewResolutionForWorkspace(
            $args['workspaceId'], $args['commitmentId'], $uid, $args['eventId'], $args['expectedVersion'],
        ));
    }

    public function resolveApply(array $state, string $uid): array {
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->resolveForWorkspace(
            $state['workspaceId'], $state['commitment']['id'], $uid, $state['actualEvent']['id'],
            $state['commitment']['version'], $state['previewHash'],
        ));
    }

    public function cancelSnapshot(array $args, string $uid, bool $lock): array {
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->previewCancellationForWorkspace(
            $args['workspaceId'], $args['commitmentId'], $uid, $args['expectedVersion'], $args['reason'],
        ));
    }

    public function cancelApply(array $state, string $uid): array {
        return self::nativeResult(fn (): array => $this->native->cashCommitments()->cancelForWorkspace(
            $state['workspaceId'], $state['commitment']['id'], $uid, $state['commitment']['version'],
            $state['reason'], $state['previewHash'],
        ));
    }

    public function authorizeCancel(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace($args['workspaceId'], $uid, $refs);
        $commitment = $this->read($args, $uid)['commitment'];
        if (($refs['budgetcheck_cash_commitment_id'] ?? $commitment['id']) !== $commitment['id']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function authorizeCreate(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace($args['workspaceId'], $uid, $refs);
        if (isset($refs['budgetcheck_cash_commitment_id'])) {
            $commitment = $this->read(['workspaceId' => $args['workspaceId'], 'commitmentId' => $refs['budgetcheck_cash_commitment_id']], $uid)['commitment'];
            if ($commitment['accountId'] !== $args['accountId'] || $commitment['commitmentIdentity'] !== $args['commitmentIdentity']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function authorizeResolve(array $args, string $uid, array $refs): void {
        $this->authorizeWorkspace($args['workspaceId'], $uid, $refs);
        $commitment = $this->read($args, $uid)['commitment'];
        if (($refs['budgetcheck_cash_commitment_id'] ?? $commitment['id']) !== $commitment['id']
            || (isset($refs['budgetcheck_treasury_event_id']) && $commitment['resolvedEventId'] !== $args['eventId'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        self::nativeResult(fn (): array => $this->native->treasury()->readEventForWorkspace($args['workspaceId'], $args['eventId'], $uid));
    }

    public static function references(array $result): array {
        $commitment = $result['commitment'];
        return [
            'budgetcheck_workspace_id' => $commitment['workspaceId'],
            'budgetcheck_treasury_account_id' => $commitment['accountId'],
            'budgetcheck_cash_commitment_id' => $commitment['id'],
            'budgetcheck_treasury_event_id' => $commitment['resolvedEventId'],
        ];
    }

    private function authorizeWorkspace(int $workspaceId, string $uid, array $refs): void {
        $this->access->managerWorkspace($workspaceId, $uid);
        if (($refs['budgetcheck_workspace_id'] ?? $workspaceId) !== $workspaceId) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    private static function nativeResult(Closure $operation): array {
        try {
            return $operation();
        } catch (\InvalidArgumentException $failure) {
            throw new BeforeEffectFailure($failure->getMessage());
        } catch (\Throwable $failure) {
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if (is_a($failure, 'OCA\\BudgetCheck\\Exception\\ConflictException')) {
                throw new BeforeEffectFailure($failure->getMessage());
            }
            throw $failure;
        }
    }
}
