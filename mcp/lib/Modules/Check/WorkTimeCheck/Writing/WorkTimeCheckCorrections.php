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
use OCA\Mcp\Modules\Check\WorkTimeCheck\Presentation\WorkTimeCheckRecords;

/** Requests own-entry corrections through the versioned native correction facade. */
final class WorkTimeCheckCorrections {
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
        [, $snapshot] = $this->prepare($arguments, $uid);
        $state = ['action' => $tool->name] + $snapshot;
        $state[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $state);
        return $this->journal->plan($tool->name, $uid, $arguments, $state);
    }

    public function execute(ToolDefinition $tool, array $arguments, string $uid): array {
        PlanState::require($arguments);
        $this->assertGrant($tool, $uid);
        $this->target($arguments, $uid);
        $result = $this->journal->execute($tool->name, $uid, $arguments, function () use ($tool, $arguments, $uid): array {
            $this->assertGrant($tool, $uid);
            [$entry, $snapshot] = $this->prepare($arguments, $uid);
            $state = ['action' => $tool->name] + $snapshot;
            if (!PlanState::matches($this->states->of($tool->name, $uid, $state), $arguments)) {
                $freshPlan = $state;
                $freshPlan[PlanState::ARGUMENT] = $this->states->of($tool->name, $uid, $freshPlan);
                throw new PlanChanged($this->journal->plan($tool->name, $uid, $arguments, $freshPlan));
            }
            $this->journal->checkpoint(['worktimecheck_entry_id' => (int)$entry->getId()]);
            try {
                $updated = $this->native->corrections()->requestOwnCorrection(
                    $entry,
                    $uid,
                    $arguments['justification'],
                    $state['after']['proposal'],
                    $state['before']['revision'],
                );
            } catch (\InvalidArgumentException $failure) {
                if ($failure->getMessage() === 'MCP_PROJECTCHECK_LINKED') {
                    throw new ToolFailure(ToolFailure::FORBIDDEN);
                }
                if ($failure->getMessage() !== 'MCP_CORRECTION_STALE') {
                    throw $failure;
                }
                throw new PlanChanged($this->preview($tool, $arguments, $uid));
            }
            if ((int)$updated->getId() !== (int)$entry->getId() || $updated->getUserId() !== $uid) {
                throw new \RuntimeException('WorkTimeCheck returned an unverifiable corrected entry.');
            }
            return ['entry' => [
                'entryId' => (int)$updated->getId(),
                'status' => (string)$updated->getStatus(),
                'summary' => WorkTimeCheckRecords::ownTimeEntry($updated),
                'approval' => $state['after']['approval'],
            ]];
        }, function () use ($arguments, $uid): void {
            $this->target($arguments, $uid);
        });
        $operationId = $result['operation']['operation_id'] ?? null;
        if (is_string($operationId)) {
            $refs = $this->journal->privateResources($uid, $operationId);
            $entryId = $refs['worktimecheck_entry_id'] ?? null;
            if (is_int($entryId) && $entryId > 0) {
                $result['operation']['resource_refs'] = ['entry_id' => $entryId];
            }
        }
        return $result;
    }

    /** @return array<string,mixed> */
    /** @return array{object,array<string,mixed>} */
    private function prepare(array $arguments, string $uid): array {
        $entry = $this->target($arguments, $uid);
        if ($entry->getStatus() === 'pending_approval' || $entry->getStatus() === 'break') {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        if (!$entry->canRequestCorrection(14) || $entry->getStartTime() === null) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $projectId = trim((string)$entry->getProjectCheckProjectId());
        $projectTimeEntryId = (int)$entry->getProjectCheckTimeEntryId();
        if ($projectId !== '' || $projectTimeEntryId > 0) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $proposal = $this->proposal($arguments);
        if ($proposal === []) {
            throw new \InvalidArgumentException('Provide at least one proposed correction.');
        }
        if ($entry->getEndTime() === null && !isset($proposal['endTime'])) {
            throw new \InvalidArgumentException('An open entry correction must include endTime.');
        }
        if (isset($proposal['endTime']) && (new \DateTime($proposal['endTime']))->getTimestamp() > time()) {
            throw new \InvalidArgumentException('endTime cannot be in the future.');
        }
        $validation = $this->native->corrections()->validateProposal($entry, $proposal);
        if ($validation !== null) {
            throw new \InvalidArgumentException((string)$validation);
        }
        $start = $entry->getStartTime();
        $end = $entry->getEndTime();
        return [$entry, [
            'target' => ['entryId' => (int)$entry->getId()],
            'before' => [
                'startTime' => $start->format('c'),
                'endTime' => $end?->format('c'),
                'status' => (string)$entry->getStatus(),
                'description' => $entry->getDescription(),
                'workLocation' => $entry->getWorkLocation(),
                'updatedAt' => $entry->getUpdatedAt()?->format('c'),
                'revision' => $entry->getContentRevision(),
                'projectCheckProjectId' => $projectId,
                'projectCheckTimeEntryId' => $projectTimeEntryId,
                'breaks' => $entry->getBreaks(),
            ],
            'after' => [
                'proposal' => $proposal,
                'approval' => $this->native->teamResolver()->hasAssignableManagerForEmployee($uid)
                    ? 'manager_approval' : 'native_auto_approval',
                'nativeEffects' => 'manager_notification_and_possible_auto_approval_notification',
            ],
        ]];
    }

    private function target(array $arguments, string $uid): object {
        $this->access->assertWriteAccess($uid);
        $corrections = $this->native->corrections();
        if (!method_exists($corrections, 'supportsMcpOwnCorrectionRequest')
            || $corrections->supportsMcpOwnCorrectionRequest() !== true
            || !method_exists($corrections, 'requestOwnCorrection')) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $this->native->ownTimeEntry($uid, $arguments['entryId']);
    }

    /** @return array<string,mixed> */
    private function proposal(array $arguments): array {
        $proposal = [];
        foreach (['startTime', 'endTime'] as $field) {
            if (isset($arguments[$field])) {
                $proposal[$field] = $this->isoInstant($arguments[$field]);
            }
        }
        if (array_key_exists('description', $arguments)) {
            $proposal['description'] = trim($arguments['description']);
        }
        if (array_key_exists('workLocation', $arguments)) {
            $location = trim($arguments['workLocation']);
            if (!in_array($location, ['', 'office', 'home', 'external'], true)) {
                throw new \InvalidArgumentException('workLocation must be office, home, external, or empty to clear.');
            }
            $proposal['workLocation'] = $location;
        }
        return $proposal;
    }

    private function isoInstant(string $value): string {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D', $value) !== 1) {
            throw new \InvalidArgumentException('Use ISO-8601 timestamps with an explicit UTC offset.');
        }
        try {
            return (new \DateTime($value))->format('c');
        } catch (\Throwable) {
            throw new \InvalidArgumentException('Use a valid ISO-8601 timestamp.');
        }
    }

    private function assertGrant(ToolDefinition $tool, string $uid): void {
        if (!($this->freshGrant)($tool->toArray(), $uid)) {
            throw new BeforeEffectFailure(ToolFailure::FORBIDDEN);
        }
    }
}
