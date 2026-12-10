<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\AnnualPlans;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCP\IDBConnection;

/** MCP read/write adapter for native immutable annual-plan revisions and booked-actual references. */
final class BudgetCheckAnnualPlans {
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function list(array $args, string $uid): array {
        $this->access->workspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->annualPlans()->listForYear(
            $args['workspaceId'], $uid, $args['calendarYear'], $args['afterId'] ?? 0, $args['limit'] ?? 50,
        ));
    }

    public function read(array $args, string $uid): array {
        $this->access->workspace($args['workspaceId'], $uid);
        return ['plan' => self::nativeResult(fn (): array => $this->native->annualPlans()->readPlan(
            $args['workspaceId'], $args['planId'], $uid, $args['revisionId'] ?? null,
        ))];
    }

    public function revisions(array $args, string $uid): array {
        $this->access->workspace($args['workspaceId'], $uid);
        return self::nativeResult(fn (): array => $this->native->annualPlans()->listRevisions(
            $args['workspaceId'], $args['planId'], $uid, $args['afterRevisionNo'] ?? 0, $args['limit'] ?? 30,
        ));
    }

    public function createSnapshot(array $args, string $uid, bool $lock): array {
        $this->checkWorkspace($args['workspaceId'], $uid, $lock);
        $payload = array_intersect_key($args, array_fill_keys(['title', 'calendarYear', 'categoryId', 'payerId', 'revision'], true));
        $preview = self::nativeResult(fn (): array => $this->native->annualPlans()->previewCreatePlan($args['workspaceId'], $uid, $payload));
        return ['workspaceId' => $args['workspaceId'], 'requestKey' => $args['requestKey'], 'payload' => $payload, 'preview' => $preview];
    }

    public function create(array $state, string $uid): array {
        $plan = self::nativeResult(fn (): array => $this->native->annualPlans()->createPlan(
            $state['workspaceId'], $uid, $state['payload'], $state['preview']['previewHash'], $state['requestKey'],
        ));
        return ['plan' => $plan];
    }

    public function revisionSnapshot(array $args, string $uid, bool $lock): array {
        $this->checkWorkspace($args['workspaceId'], $uid, $lock);
        $revision = $args['revision'];
        $preview = self::nativeResult(fn (): array => $this->native->annualPlans()->previewRevision(
            $args['workspaceId'], $args['planId'], $uid, $revision,
        ));
        return ['workspaceId' => $args['workspaceId'], 'planId' => $args['planId'], 'requestKey' => $args['requestKey'],
            'revision' => $revision, 'preview' => $preview];
    }

    public function appendRevision(array $state, string $uid): array {
        $plan = self::nativeResult(fn (): array => $this->native->annualPlans()->appendRevision(
            $state['workspaceId'], $state['planId'], $uid, $state['revision'],
            $state['preview']['previewHash'], $state['requestKey'],
        ));
        return ['plan' => $plan];
    }

    public function actualSnapshot(array $args, string $uid, bool $lock): array {
        $this->checkWorkspace($args['workspaceId'], $uid, $lock);
        $payerUid = $args['payerId'] ?? null;
        $preview = self::nativeResult(fn (): array => $this->native->annualPlans()->previewBookedActual(
            $args['workspaceId'], $args['planId'], $args['transactionId'], $uid, $payerUid,
        ));
        return ['workspaceId' => $args['workspaceId'], 'planId' => $args['planId'], 'transactionId' => $args['transactionId'],
            'payerId' => $payerUid, 'requestKey' => $args['requestKey'], 'preview' => $preview];
    }

    public function linkActual(array $state, string $uid): array {
        $plan = self::nativeResult(fn (): array => $this->native->annualPlans()->linkBookedActual(
            $state['workspaceId'], $state['planId'], $state['transactionId'], $uid,
            $state['preview']['previewHash'], $state['requestKey'], $state['payerId'],
        ));
        return ['plan' => $plan];
    }

    public function authorizePlan(array $args, string $uid, array $refs): void {
        if (($refs['budgetcheck_workspace_id'] ?? $args['workspaceId']) !== $args['workspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $refPlanId = $refs['budgetcheck_annual_plan_id'] ?? null;
        if ($refPlanId !== null && isset($args['planId']) && $refPlanId !== $args['planId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $ownsTransaction = !$this->db->inTransaction();
        if ($ownsTransaction) { $this->db->beginTransaction(); }
        try {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($this->db, $args['workspaceId']);
            $this->access->managerWorkspace($args['workspaceId'], $uid);
            $planId = $refPlanId ?? $args['planId'] ?? null;
            if ($planId !== null) {
                self::nativeResult(fn (): array => $this->native->annualPlans()->readPlan($args['workspaceId'], $planId, $uid));
            }
            if ($ownsTransaction) { $this->db->commit(); }
        } catch (\Throwable $error) {
            if ($ownsTransaction && $this->db->inTransaction()) { $this->db->rollBack(); }
            throw $error;
        }
    }

    public static function references(array $result): array {
        return ['budgetcheck_workspace_id' => (int)$result['plan']['workspaceId'],
            'budgetcheck_annual_plan_id' => (int)$result['plan']['id']];
    }

    public static function planReferences(array $result): array { return self::references($result); }

    private function checkWorkspace(int $workspaceId, string $uid, bool $lock): void {
        if ($lock) {
            $native = 'OCA\\BudgetCheck\\Service\\WorkspaceRowLock';
            $native::acquire($this->db, $workspaceId);
        }
        $this->access->managerWorkspace($workspaceId, $uid);
    }

    /** @param \Closure():array $effect */
    private static function nativeResult(\Closure $effect): array {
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
