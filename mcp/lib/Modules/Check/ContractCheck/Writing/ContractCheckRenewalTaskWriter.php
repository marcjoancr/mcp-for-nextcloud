<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Db\RenewalTaskBindingStore;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ManageRenewalTask;
use OCP\IDBConnection;
use OCA\Mcp\Mcp\Confirmation\SharedCollectionNotice;

/** Confirmed, same-owner renewal reminder coordinator. Durable VTODO binding is internal MCP metadata. */
final class ContractCheckRenewalTaskWriter implements ContractCheckRenewalTaskOperations {
    private const TOOL = 'contractcheck_upsert_renewal_task';

    public function __construct(
        private ContractCheckAccess $access,
        private StableRenewalTaskDav $dav,
        private RenewalTaskBindingStore $bindings,
        private SharedCollectionNotice $sharedNotice,
        private PlanState $states,
        private OperationJournal $journal,
        private IDBConnection $db,
        private Closure $freshGrant,
    ) {}

    public function preview(array $arguments, string $uid): array {
        $snapshot = $this->current($arguments, $uid);
        $state = $this->state($snapshot);
        return $this->journal->plan(self::TOOL, $uid, $arguments, [
            'action' => self::TOOL,
            'message' => 'No task was changed. Review the current contract deadline, selected calendar, task fields and shared-calendar notice, then confirm this operation.',
            'contract' => ['id' => $snapshot['contractId'], 'revision' => $snapshot['revision']],
            'beforeTask' => $snapshot['beforeTask'],
            'task' => $snapshot['task'],
            'deadlineInstanceId' => $snapshot['instanceId'],
            'calendar' => ['id' => $snapshot['calendarId'], 'path' => $snapshot['calendar']],
            'etag' => $snapshot['etag'],
            'shared' => $snapshot['shared'],
            PlanState::ARGUMENT => $this->states->of(self::TOOL, $uid, $state),
        ]);
    }

    public function execute(array $arguments, string $uid): array {
        PlanState::require($arguments);
        $this->assertGrant($uid);
        $this->access->requireAccess($uid);
        $actor = $this->journal->actor($uid);

        $reconciliation = null;
        $result = $this->journal->execute(
            self::TOOL,
            $uid,
            $arguments,
            function () use ($arguments, $uid, $actor): array {
                $snapshot = BeforeEffectFailure::preflight(fn () => $this->current($arguments, $uid));
                if (!PlanState::matches($this->states->of(self::TOOL, $uid, $this->state($snapshot)), $arguments)) {
                    throw new PlanChanged($this->preview($arguments, $uid));
                }
                BeforeEffectFailure::preflight(fn () => $this->assertSharedAcknowledged($snapshot, $arguments));

                $this->journal->atomicLocal($this->db, function () use ($actor, $snapshot): void {
                    $this->bindings->bind($actor, $snapshot['contractId'], $snapshot['calendarId']);
                    $this->journal->checkpoint([
                        'contractcheck_contract_id' => $snapshot['contractId'],
                        'contractcheck_renewal_calendar_id' => $snapshot['calendarId'],
                        'contractcheck_renewal_task_uid' => $snapshot['uid'],
                        'contractcheck_renewal_task_digest' => StableRenewalTaskDav::taskDigest($snapshot['task'], $snapshot['instanceId']),
                    ]);
                });

                $this->assertGrant($uid);
                $this->journal->assertActor($uid, $actor);
                return $this->dav->upsert(
                    $snapshot['contractId'],
                    $snapshot['revision'],
                    $snapshot['calendar'],
                    $uid,
                    $actor,
                    $snapshot['calendarId'],
                    $snapshot['etag'],
                );
            },
            function (array $receipt) use ($arguments, $uid, $actor, &$reconciliation): void {
                $this->assertGrant($uid);
                $this->access->requireAccess($uid);
                if (($receipt['state'] ?? null) === 'failed_before_effect') {
                    return;
                }
                $refs = $this->journal->privateResources($uid, (string)$receipt['operation_id']);
                $contractId = (int)($refs['contractcheck_contract_id'] ?? 0);
                $calendarId = (int)($refs['contractcheck_renewal_calendar_id'] ?? 0);
                $taskUid = $refs['contractcheck_renewal_task_uid'] ?? null;
                $expected = $refs['contractcheck_renewal_task_digest'] ?? null;
                if ($contractId !== (int)$arguments['contractId'] || !is_string($taskUid) || !is_string($expected)) {
                    $reconciliation = ['matches' => false, 'task' => null, 'etag' => null];
                    return;
                }
                $binding = $this->bindings->get($actor, $contractId);
                if ($binding === null || $binding['calendarId'] !== $calendarId || $taskUid !== StableRenewalTaskDav::stableUid($actor, $contractId)) {
                    $reconciliation = ['matches' => false, 'task' => null, 'etag' => null];
                    return;
                }
                $reconciliation = $this->dav->reconcile(
                    $contractId,
                    (string)$arguments['calendar'],
                    $calendarId,
                    $expected,
                    $uid,
                    $actor,
                );
            },
            'contractcheck-renewal:' . (int)$arguments['contractId'],
        );
        $this->assertGrant($uid);
        $this->access->requireAccess($uid);
        if ($reconciliation !== null) {
            $result['reconciliation'] = $reconciliation['matches']
                ? ['state' => 'task_found', 'task' => $reconciliation['task'], 'etag' => $reconciliation['etag']]
                : ['state' => 'not_confirmed', 'message' => 'No exact matching task was found. The original operation is unchanged; do not retry with a new operation until inspected.'];
        }
        return $result;
    }

    private function current(array $arguments, string $uid): array {
        $this->assertGrant($uid);
        $this->access->requireAccess($uid);
        $actor = $this->journal->actor($uid);
        $contractId = (int)$arguments['contractId'];
        $revision = (int)$arguments['revision'];
        $inspection = $this->dav->inspect($contractId, $revision, (string)$arguments['calendar'], $uid, $actor);
        $binding = $this->bindings->get($actor, $contractId);
        if ($binding !== null && $binding['calendarId'] !== $inspection['calendarId']) {
            throw new ToolFailure('This contract renewal task is bound to another calendar. Use an explicit move operation.');
        }
        $calendarArray = $this->calendarSummary($inspection);
        $shared = $this->sharedNotice->forCollection($calendarArray, $uid);
        return [
            'contractId' => $contractId,
            'revision' => $revision,
            'calendarId' => $inspection['calendarId'],
            'calendar' => $inspection['calendar'],
            'uid' => $inspection['uid'],
            'instanceId' => $inspection['deadlineInstanceId'],
            'etag' => $inspection['etag'],
            'task' => [
                'uid' => $inspection['uid'],
                'summary' => $inspection['task']['summary'],
                'description' => $inspection['task']['description'],
                'due' => $inspection['task']['due'],
                'categories' => $inspection['task']['categories'],
                'status' => $inspection['task']['status'],
                'percentComplete' => $inspection['task']['percentComplete'],
            ],
            'beforeTask' => $inspection['beforeTask'],
            'shared' => $shared === null ? [] : [$shared],
        ];
    }

    private function calendarSummary(array $inspection): \OCA\Mcp\Platform\Dav\Collections\Collection {
        return new \OCA\Mcp\Platform\Dav\Collections\Collection(
            $inspection['calendarId'],
            basename(rtrim($inspection['calendar'], '/')),
            $inspection['calendarName'],
            $inspection['calendarOwnerId'],
            $inspection['calendarOwnerPrincipal'],
            $inspection['calendarWritable'],
            $inspection['calendar'],
        );
    }

    private function state(array $snapshot): array {
        return [
            'contractId' => $snapshot['contractId'],
            'revision' => $snapshot['revision'],
            'calendar' => $snapshot['calendar'],
            'calendarId' => $snapshot['calendarId'],
            'task' => $snapshot['task'],
            'beforeTask' => $snapshot['beforeTask'],
            'instanceId' => $snapshot['instanceId'],
            'etag' => $snapshot['etag'],
            'shared' => $snapshot['shared'],
        ];
    }

    private function assertSharedAcknowledged(array $snapshot, array $arguments): void {
        if ($snapshot['shared'] !== [] && ($arguments['confirm_shared'] ?? false) !== true) {
            throw new ToolFailure('Confirm the change to the shared task calendar with confirm_shared=true.');
        }
    }

    private function assertGrant(string $uid): void {
        if (!(($this->freshGrant)(ManageRenewalTask::definition()->toArray(), $uid))) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }
}
