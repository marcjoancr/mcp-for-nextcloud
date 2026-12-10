<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Workflows;

use OCA\Mcp\Mcp\Operations\ActorRetired;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ActivateContract;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\CreateContractDraft;
use OCA\Mcp\Modules\Check\ContractCheck\Tools\ManageRenewalTask;
use OCA\Mcp\Modules\Check\ContractCheck\Writing\StableRenewalTaskDav;
use OCA\Mcp\Modules\Check\Reading\CheckSourceReader;
use OCA\Mcp\Modules\Check\Workflows\WorkflowSteps;

final class ContractReminderWorkflow {
    public function __construct(
        private CheckSourceReader $source,
        private WorkflowSteps $steps,
        private OperationJournal $journal,
        private StableRenewalTaskDav $reminders,
    ) {}

    public function plan(array $args, string $uid): array {
        $targets = array_intersect_key($args, array_flip(['draft', 'draftOperationId', 'contractId']));
        if (count($targets) !== 1 || (isset($args['draft'], $args['reminderOperationId']))) {
            throw new \InvalidArgumentException('Choose a new draft, one original draft receipt, or an exact contract.');
        }
        if (!$this->source->allows($uid, ManageRenewalTask::definition()->name)) {
            return ['stage' => 'renewal_reminder', 'reminder' => ['state' => 'unavailable']];
        }
        if (isset($args['draft'])) {
            return ['stage' => 'create_contract_draft', 'draft' => $this->steps->preview(CreateContractDraft::definition(), $args['draft'], $uid)];
        }

        $contractId = $args['contractId'] ?? null;
        if (isset($args['draftOperationId'])) {
            $receipt = $this->steps->localReceipt(CreateContractDraft::definition()->name, $args['draftOperationId'], $uid);
            if ($receipt['state'] !== 'applied') {
                return ['stage' => 'create_contract_draft', 'draft' => $receipt];
            }
            $contractId = $receipt['privateReferences']['contractcheck_contract_id'] ?? null;
        }
        if (!is_int($contractId) || $contractId < 1) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $contract = $this->source->read('contractcheck_read_contract', ['id' => $contractId], $uid)['contract'] ?? null;
        if ($contract === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        $target = ['contractId' => $contractId, 'revision' => $contract['revision']];
        if (isset($args['reminderOperationId'])) {
            return $target + $this->verifyReminder($args['reminderOperationId'], $contractId, $args['calendar'], $uid);
        }
        if ($contract['status'] === 'draft') {
            return $target + [
                'stage' => 'activate_contract',
                'activation' => $this->steps->preview(ActivateContract::definition(), ['id' => $contractId, 'revision' => $contract['revision']], $uid),
            ];
        }
        return $target + [
            'stage' => 'renewal_reminder',
            'reminder' => $this->steps->preview(ManageRenewalTask::definition(), $target + ['calendar' => $args['calendar']], $uid),
        ];
    }

    private function verifyReminder(string $id, int $contractId, string $calendar, string $uid): array {
        $stage = ['stage' => 'renewal_reminder'];
        try {
            $receipt = $this->journal->get($uid, $id);
            if (($receipt['tool'] ?? null) !== ManageRenewalTask::definition()->name) {
                return $stage + ['reminder' => ['state' => 'unavailable']];
            }
            $refs = $this->journal->privateResources($uid, $id);
            $actor = $this->journal->actor($uid);
        } catch (ActorRetired) {
            return $stage + ['reminder' => ['state' => 'unavailable']];
        }

        if ($receipt['state'] === 'failed_before_effect') {
            return $stage + ['reminder' => ['state' => 'rejected_before_effect']];
        }
        $calendarId = $refs['contractcheck_renewal_calendar_id'] ?? null;
        $digest = $refs['contractcheck_renewal_task_digest'] ?? null;
        if (($refs['contractcheck_contract_id'] ?? null) !== $contractId || !is_int($calendarId) || !is_string($digest)
            || ($refs['contractcheck_renewal_task_uid'] ?? null) !== StableRenewalTaskDav::stableUid($actor, $contractId)) {
            return $stage + ['reminder' => ['state' => $receipt['state'] === 'running' ? 'pending' : 'unavailable']];
        }
        $result = $this->reminders->reconcile($contractId, $calendar, $calendarId, $digest, $uid, $actor);
        if (!$result['matches']) {
            return $stage + ['reminder' => ['state' => 'indeterminate']];
        }
        return ['stage' => 'completed', 'reminder' => ['state' => 'applied', 'taskUid' => $result['task']['uid']]];
    }
}
