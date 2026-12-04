<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\WorkTimeCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Access\WorkTimeCheckAccess;
use OCA\Mcp\Modules\Check\WorkTimeCheck\Integration\WorkTimeCheckNativeServices;
use OCP\AppFramework\Db\DoesNotExistException;

/** Creates an own, pending manual time entry without triggering native notifications. */
final class WorkTimeCheckManualEntries {
    /** @var array<string, object> */
    private array $preparedEntries = [];
    /** @var null|array{key:string,times:array{date:string,timezone:string,start:\DateTime,end:\DateTime}} */
    private ?array $lockedTimes = null;

    public function __construct(
        private WorkTimeCheckAccess $access,
        private WorkTimeCheckNativeServices $native,
    ) {}

    /** @return array<string, mixed> */
    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->assertRequestAllowed($uid);
        if ($lock) {
            if ($this->lockedTimes === null || $this->lockedTimes['key'] !== self::requestKey($arguments)) {
                throw new \LogicException('A WorkTimeCheck write must hold its native locks before snapshot.');
            }
            $times = $this->lockedTimes['times'];
            if ($this->native->timeZone()->storageTimeZoneName() !== $times['timezone']) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
        } else {
            $times = $this->times($arguments);
        }
        $justification = trim($arguments['justification']);
        if (mb_strlen($justification) < 10) {
            throw new \InvalidArgumentException('A justification of at least 10 characters is required.');
        }
        $entry = $this->newPendingEntry($arguments, $uid, $times);
        $timeTracking = $this->native->timeTracking();
        $timeTracking->pinSplitContextForEntry($entry, $uid);
        $timeTracking->calculateAndSetAutomaticBreak($entry);
        $timeTracking->adjustEndTimeForDailyMaximum($entry);

        $rest = $this->native->compliance()->checkRestPeriodForStartTime($uid, $entry->getStartTime());
        if (($rest['valid'] ?? false) !== true) {
            throw new \InvalidArgumentException('The requested start time does not satisfy the required rest period.');
        }
        $overlap = $this->native->timeEntryMapper()->findOverlapping($uid, $entry->getStartTime(), $entry->getEndTime());
        if ($overlap !== []) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $entry->setCountableMinBreakMinutes($this->minimumBreakMinutes($uid));
        if ($entry->validate() !== []) {
            throw new \InvalidArgumentException('The requested time entry does not satisfy WorkTimeCheck validation.');
        }
        $this->native->monthClosure()->assertTimeEntryMutable($entry);
        $breaks = $this->plannedBreaks($entry);
        $state = [
            'target' => ['ownerUid' => $uid],
            'after' => [
                'date' => $times['date'],
                'timezone' => $times['timezone'],
                'startTime' => $entry->getStartTime()->format('Y-m-d H:i:s'),
                'endTime' => $entry->getEndTime()->format('Y-m-d H:i:s'),
                'description' => $entry->getDescription() ?? '',
                'justification' => $justification,
                'workLocation' => $entry->getWorkLocation(),
                'breaks' => $breaks,
            ],
        ];
        if ($lock) {
            $this->preparedEntries = [];
            $this->preparedEntries[self::stateKey($state, $uid)] = $entry;
        }

        return $state;
    }

    /** @return array<string, mixed> */
    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        $key = self::stateKey($state, $uid);
        $entry = $this->preparedEntries[$key] ?? null;
        unset($this->preparedEntries[$key]);
        if ($entry === null || $entry->getUserId() !== $uid
            || $entry->getStartTime()->format('Y-m-d H:i:s') !== $after['startTime']
            || $entry->getEndTime()->format('Y-m-d H:i:s') !== $after['endTime']
            || $entry->getWorkLocation() !== $after['workLocation']
            || ($entry->getDescription() ?? '') !== $after['description']
            || $this->plannedBreaks($entry) !== $after['breaks']) {
            throw new \LogicException('The locked WorkTimeCheck entry does not match the confirmed plan.');
        }
        $this->native->corrections()->prepareManualPending($entry, $after['justification']);
        $saved = $this->native->timeEntryMapper()->insert($entry);
        $this->native->auditLog()->logAction(
            $uid,
            'time_entry_manual_create_requested',
            'time_entry',
            $saved->getId(),
            null,
            $saved->getSummary(),
        );
        return ['entryId' => $saved->getId(), 'status' => $saved->getStatus(), 'entry' => $saved->getSummary()];
    }

    /** @param array<string, int> $privateRefs */
    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->assertRequestAllowed($uid);
        if (isset($privateRefs['worktimecheck_entry_id'])) {
            try {
                $entry = $this->native->timeEntryMapper()->find($privateRefs['worktimecheck_entry_id']);
            } catch (DoesNotExistException) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            if ($entry === null || $entry->getUserId() !== $uid || !$entry->getIsManualEntry()) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $data = json_decode($entry->getJustification() ?? '{}', true);
            if (!is_array($data) || ($data['type'] ?? null) !== 'manual_create') {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    /** @return array<string, int> */
    public function references(array $result): array {
        $id = $result['entryId'] ?? null;
        if (!is_int($id) || $id < 1) {
            throw new \LogicException('WorkTimeCheck did not return a valid manual entry ID.');
        }
        return ['worktimecheck_entry_id' => $id];
    }

    /** Holds native lock tiers before CheckLocalWrite opens the transaction and through its receipt commit. */
    public function withWriteLocks(array $arguments, string $uid, callable $execute): mixed {
        $this->access->assertAppAccess($uid);
        $times = $this->times($arguments);
        $this->lockedTimes = ['key' => self::requestKey($arguments), 'times' => $times];
        try {
            return $this->native->timeTracking()->withUserMutationLock($uid, function () use ($uid, $times, $execute): mixed {
                $guard = $this->native->monthClosure();
                $keys = $guard->acquireMutableRangeLocks($uid, $times['start'], $times['end']);
                try {
                    return $execute();
                } finally {
                    $guard->releaseMutableRangeLocks($keys);
                }
            });
        } finally {
            $this->preparedEntries = [];
            $this->lockedTimes = null;
        }
    }

    private function assertRequestAllowed(string $uid): void {
        $this->access->assertAppAccess($uid);
        $settings = $this->native->captureMethods()->getSettings($uid);
        if (($settings['manualTimeEntryEnabled'] ?? false) !== true
            || ($settings['manualTimeEntriesRequireApproval'] ?? false) !== true
            || !$this->native->teamResolver()->hasAssignableManagerForEmployee($uid)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    /** @return array{date:string,timezone:string,start:\DateTime,end:\DateTime} */
    private function times(array $arguments): array {
        $date = $arguments['date'] ?? null;
        $startTime = $arguments['startTime'] ?? null;
        $endTime = $arguments['endTime'] ?? null;
        if (!is_string($date) || preg_match('/^\\d{4}-\\d{2}-\\d{2}$/D', $date) !== 1
            || !is_string($startTime) || preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/D', $startTime) !== 1
            || !is_string($endTime) || preg_match('/^(?:[01]\\d|2[0-3]):[0-5]\\d$/D', $endTime) !== 1) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM-DD date and HH:MM start and end times.');
        }
        $zone = $this->native->timeZone();
        $day = $zone->parseStrictDate($date)->format('Y-m-d');
        $start = $zone->parseClientDateTime($day . ' ' . $startTime . ':00');
        $end = $zone->parseClientDateTime($day . ' ' . $endTime . ':00');
        if ($end <= $start) {
            $end->modify('+1 day');
        }
        return ['date' => $day, 'timezone' => $zone->storageTimeZoneName(), 'start' => $start, 'end' => $end];
    }

    /** @param array{start:\DateTimeInterface,end:\DateTimeInterface} $times */
    private function newPendingEntry(array $arguments, string $uid, array $times): object {
        $entry = $this->native->newTimeEntry();
        $zone = $this->native->timeZone();
        $start = \DateTime::createFromInterface($times['start']);
        $end = \DateTime::createFromInterface($times['end']);
        $entry->setUserId($uid);
        $entry->setStartTime($start);
        $entry->setEndTime($end);
        $entry->setDescription(isset($arguments['description']) ? trim($arguments['description']) : null);
        $entry->setWorkLocation($this->native->workLocations()->resolveForNewEntry($uid, $arguments['workLocation'] ?? null, $start));
        $entry->setStatus('pending_approval');
        $entry->setIsManualEntry(true);
        $entry->setJustification(trim($arguments['justification']));
        $now = $zone->nowInStorage();
        $entry->setCreatedAt($now);
        $entry->setUpdatedAt(clone $now);
        return $entry;
    }

    private function minimumBreakMinutes(string $uid): int {
        $profile = $this->native->laborLawProfiles()->getProfile($uid);
        $minutes = $profile->minBreakMinutes ?? null;
        return is_int($minutes) && $minutes > 0 ? $minutes : 15;
    }

    /** @return list<array{start:string,end:string,minutes:int,automatic:bool}> */
    private function plannedBreaks(object $entry): array {
        $raw = $entry->getBreaks();
        $breaks = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($breaks)) {
            return [];
        }
        $planned = [];
        foreach ($breaks as $break) {
            if (!is_array($break) || !is_string($break['start'] ?? null) || !is_string($break['end'] ?? null)) {
                continue;
            }
            $minutes = $break['duration_minutes'] ?? null;
            if (!is_int($minutes) || $minutes < 0) {
                continue;
            }
            $planned[] = [
                'start' => $break['start'],
                'end' => $break['end'],
                'minutes' => $minutes,
                'automatic' => ($break['automatic'] ?? false) === true,
            ];
        }
        return $planned;
    }

    private static function stateKey(array $state, string $uid): string {
        return hash('sha256', json_encode([$uid, $state['target'], $state['after']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    private static function requestKey(array $arguments): string {
        return hash('sha256', json_encode([
            $arguments['date'] ?? null,
            $arguments['startTime'] ?? null,
            $arguments['endTime'] ?? null,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
