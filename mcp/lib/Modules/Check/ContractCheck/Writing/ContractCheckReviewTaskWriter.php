<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckReader;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\CreateReviewTask;
use OCA\Mcp\Modules\Tasks\Creation\TaskCreator;
use Closure;

/** Confirmed ContractCheck→Tasks writer. DAV effects are idempotent by operation-derived UID. */
final class ContractCheckReviewTaskWriter implements ContractCheckReviewTaskOperations {
    private const TOOL = 'contractcheck_create_review_task';

    public function __construct(
        private ContractCheckAccess $access,
        private ContractCheckReader $contracts,
        private TaskCreator $tasks,
        private PlanState $states,
        private OperationJournal $journal,
        private Closure $freshGrant,
    ) {}

    public function preview(array $arguments, string $uid): array {
        $this->assertGrant($uid);
        $this->access->requireAccess($uid);
        [$contract, $payload] = $this->current($arguments, $uid);
        $taskPlan = $this->tasks->preview($payload, $uid);
        $state = $this->state($arguments, $contract, $taskPlan);
        return $this->journal->plan(self::TOOL, $uid, $arguments, [
            'action' => self::TOOL,
            'message' => 'No task was created. Review the contract revision, task details and shared-calendar notice, then confirm this operation.',
            'contract' => $contract,
            'task' => $taskPlan['after'] ?? null,
            'calendar' => $taskPlan['calendar'] ?? null,
            'shared' => $taskPlan['shared'] ?? [],
            PlanState::ARGUMENT => $this->states->of(self::TOOL, $uid, $state),
        ]);
    }

    public function execute(array $arguments, string $uid): array {
        PlanState::require($arguments);
        // Validate consent before reserving the operation: a missing shared-calendar acknowledgment must be
        // correctable on this same operation_id without leaving a failed receipt behind.
        [$contract, $payload, $taskPlan] = $this->currentPlan($arguments, $uid);
        $state = $this->state($arguments, $contract, $taskPlan);
        if (!PlanState::matches($this->states->of(self::TOOL, $uid, $state), $arguments)) {
            throw new PlanChanged($this->preview($arguments, $uid));
        }
        BeforeEffectFailure::preflight(fn () => $this->tasks->assertAcknowledged($taskPlan, $arguments));
        $recovered = null;
        $result = $this->journal->execute(
            self::TOOL,
            $uid,
            $arguments,
            function () use ($arguments, $uid): array {
                [$contract, $payload, $taskPlan] = BeforeEffectFailure::preflight(fn () => $this->currentPlan($arguments, $uid));
                $state = $this->state($arguments, $contract, $taskPlan);
                if (!PlanState::matches($this->states->of(self::TOOL, $uid, $state), $arguments)) {
                    throw new PlanChanged($this->preview($arguments, $uid));
                }
                BeforeEffectFailure::preflight(fn () => $this->tasks->assertAcknowledged($taskPlan, $arguments));
                if (($arguments['confirm_shared'] ?? false) === true) {
                    $payload['confirm_shared'] = true;
                }
                $stableUid = $this->stableUid($uid, $this->journal->activeId($uid), $arguments);
                $this->journal->checkpoint([
                    'contractcheck_contract_id' => (int)$arguments['contractId'],
                    'contractcheck_review_task_uid' => $stableUid,
                ]);
                return $this->tasks->executeStable($payload, $uid, $stableUid);
            },
            function (array $receipt) use ($arguments, $uid, &$recovered): void {
                $this->assertGrant($uid);
                $this->access->requireAccess($uid);
                [, $payload] = $this->current($arguments, $uid);
                $refs = $this->journal->privateResources($uid, (string)$receipt['operation_id']);
                if (($refs['contractcheck_contract_id'] ?? null) !== (int)$arguments['contractId']
                    || !is_string($refs['contractcheck_review_task_uid'] ?? null)) {
                    throw new ToolFailure('Review task identity is unavailable; inspect the original operation.');
                }
                $stableUid = $refs['contractcheck_review_task_uid'];
                // This callback runs for replay only. It never writes; an absent or conflicting object stays uncertain.
                $recovered = $this->tasks->recoverStable($payload, $uid, $stableUid);
            },
        );
        $this->assertGrant($uid);
        $this->access->requireAccess($uid);
        if ($recovered !== null) {
            $result = $recovered + $result;
        }
        return $result;
    }

    /** @return array{array<string,mixed>,array<string,mixed>} */
    private function current(array $arguments, string $uid): array {
        $prepared = $this->contracts->prepareReviewTask((int)$arguments['contractId'], (string)$arguments['calendar'], $uid);
        $contract = $prepared['contract'];
        if ((int)$contract['revision'] !== (int)$arguments['revision']) {
            throw new ToolFailure('Contract revision changed; prepare a new review task.');
        }
        return [$contract, $prepared['tasksCreateTaskArguments']];
    }

    /** @return array{array<string,mixed>,array<string,mixed>,array<string,mixed>} */
    private function currentPlan(array $arguments, string $uid): array {
        $this->assertGrant($uid);
        $this->access->requireAccess($uid);
        [$contract, $payload] = $this->current($arguments, $uid);
        return [$contract, $payload, $this->tasks->preview($payload, $uid)];
    }

    private function state(array $arguments, array $contract, array $taskPlan): array {
        return [
            'contractId' => (int)$arguments['contractId'],
            'revision' => (int)$arguments['revision'],
            'calendar' => (string)$arguments['calendar'],
            'contract' => $contract,
            'task' => $taskPlan['after'] ?? null,
            'calendarPlan' => $taskPlan['calendar'] ?? null,
            'shared' => $taskPlan['shared'] ?? [],
        ];
    }

    private function stableUid(string $uid, string $operationId, array $arguments): string {
        return 'contract-review-' . hash('sha256', $uid . "\0" . $operationId . "\0" . (int)$arguments['contractId'] . "\0" . (string)$arguments['calendar']) . '@mcp';
    }

    private function assertGrant(string $uid): void {
        if (!(($this->freshGrant)(CreateReviewTask::definition()->toArray(), $uid))) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }
}
