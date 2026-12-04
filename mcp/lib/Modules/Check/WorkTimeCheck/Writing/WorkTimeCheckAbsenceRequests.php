<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Confirmation\PlanChanged;
use OCA\Mcp\Mcp\Confirmation\PlanState;
use OCA\Mcp\Mcp\Operations\BeforeEffectFailure;
use OCA\Mcp\Mcp\Operations\OperationJournal;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;

/** Creates the current user's own absence through WorkTimeCheck's validated native service. */
final class WorkTimeCheckAbsenceRequests {
    /** @param Closure(array<string,mixed>,string):bool $freshGrant */
    public function __construct(
        private PlanState $states,
        private OperationJournal $journal,
        private WorkTimeCheckAccess $access,
        private WorkTimeCheckNativeServices $native,
        private Closure $freshGrant,
    ) {}

    public function preview(ToolDefinition $tool, array $arguments, string $uid): array {
        $this->assertGrant($tool, $uid);
        $state = ['action' => $tool->name] + $this->snapshot($arguments, $uid);
        $state[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $state);
        return $this->journal->plan($tool->name, $uid, $arguments, $state);
    }

    public function execute(ToolDefinition $tool, array $arguments, string $uid): array {
        PlanState::require($arguments);
        $this->assertGrant($tool, $uid);
        $this->snapshot($arguments, $uid);
        $result = $this->journal->execute($tool->name, $uid, $arguments, function () use ($tool, $arguments, $uid): array {
            $this->assertGrant($tool, $uid);
            $state = ['action' => $tool->name] + $this->snapshot($arguments, $uid);
            if (!PlanState::matches($this->states->of($tool->name, $uid, $state), $arguments)) {
                throw new PlanChanged($this->preview($tool, $arguments, $uid));
            }
            $this->journal->checkpoint(['worktimecheck_absence_owner_uid' => $uid]);
            $absence = $this->native->absenceService()->createAbsence($state['absence'], $uid);
            $id = (int)$absence->getId();
            if ($id < 1 || $absence->getUserId() !== $uid) {
                throw new \RuntimeException('WorkTimeCheck returned an unverifiable absence.');
            }
            $this->journal->checkpoint(['worktimecheck_absence_id' => $id]);
            return ['absence' => [
                'absenceId' => $id,
                'type' => (string)$absence->getType(),
                'startDate' => $absence->getStartDate()->format('Y-m-d'),
                'endDate' => $absence->getEndDate()->format('Y-m-d'),
                'days' => (float)$absence->getDays(),
                'status' => (string)$absence->getStatus(),
            ]];
        }, function () use ($arguments, $uid): void {
            $this->snapshot($arguments, $uid);
        });
        $operationId = $result['operation']['operation_id'] ?? null;
        if (is_string($operationId)) {
            $refs = $this->journal->privateResources($uid, $operationId);
            $absenceId = $refs['worktimecheck_absence_id'] ?? null;
            if (is_int($absenceId) && $absenceId > 0) {
                $result['operation']['resource_refs'] = ['absence_id' => $absenceId];
            }
        }
        return $result;
    }

    private function snapshot(array $arguments, string $uid): array {
        $this->access->assertWriteAccess($uid);
        $type = $arguments['type'];
        $start = $this->date($arguments['startDate']);
        $end = $this->date($arguments['endDate']);
        if ($end < $start) {
            throw new \InvalidArgumentException('endDate must be on or after startDate.');
        }
        $reason = trim($arguments['reason'] ?? '');
        $assignableManager = $this->native->teamResolver()->hasAssignableManagerForEmployee($uid);
        $absence = [
            'type' => $type,
            'start_date' => $start,
            'end_date' => $end,
        ];
        if ($reason !== '') {
            $absence['reason'] = $reason;
        }
        return [
            'target' => ['ownerUid' => $uid],
            'absence' => $absence,
            'nativeOutcome' => $assignableManager ? 'pending_approval' : 'auto_approved_if_native_policy_unchanged',
            'nativeNotifications' => [
                'hrOffice' => true,
                'manager' => $assignableManager,
                'absenceCalendarMail' => !$assignableManager,
            ],
        ];
    }

    private function date(mixed $value): string {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) !== 1) {
            throw new \InvalidArgumentException('Use valid YYYY-MM-DD startDate and endDate values.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Use valid YYYY-MM-DD startDate and endDate values.');
        }
        return $value;
    }

    private function assertGrant(ToolDefinition $tool, string $uid): void {
        if (!($this->freshGrant)($tool->toArray(), $uid)) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }
}
