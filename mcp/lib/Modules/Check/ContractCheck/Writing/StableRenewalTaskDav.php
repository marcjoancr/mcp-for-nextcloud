<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Reading\ContractCheckReader;
use OCA\Mcp\Modules\Tasks\Content\TaskDocument;
use OCA\Mcp\Modules\Tasks\Content\TaskPatch;
use OCA\Mcp\Modules\Tasks\Content\TaskPolicy;
use OCA\Mcp\Modules\Tasks\Execution\TaskWriter;
use OCA\Mcp\Platform\Dav\CalDav\ObjectStore;
use OCA\Mcp\Platform\Dav\CalDav\ScopedCollectionAccess;
use OCA\Mcp\Platform\Dav\Collections\Collection;
use OCP\AppFramework\Utility\ITimeFactory;
use Sabre\VObject\Component\VCalendar;

/**
 * Internal deterministic VTODO read/upsert seam for a confirmed renewal-task coordinator.
 * Callers must provide durable operation receipts, a pinned calendar mapping, confirmation,
 * and renewal/status policy. This class sends no notifications.
 */
final class StableRenewalTaskDav {
    private const MARKER = 'X-MCP-CONTRACTCHECK-RENEWAL-ID';
    private const INSTANCE = 'X-MCP-CONTRACTCHECK-DEADLINE-INSTANCE';

    public function __construct(
        private ContractCheckReader $contracts,
        private ScopedCollectionAccess $calendars,
        private ObjectStore $objects,
        private TaskDocument $documents,
        private TaskPatch $patch,
        private TaskPolicy $policy,
        private TaskWriter $writer,
        private ITimeFactory $time,
    ) {}

    /**
     * Read-only plan. The returned ETag (including null for absence) and calendarId must
     * be carried into upsert; an intervening object/calendar change is rejected.
     * @return array{contractId:int,revision:int,calendarId:int,calendar:string,uid:string,etag:?string,task:array<string,mixed>}
     */
    public function inspect(int $contractId, int $revision, string $calendarPath, string $uid, string $actor): array {
        [$contract, $calendar, $stableUid, $marker, $payload] = $this->current($contractId, $revision, $calendarPath, $uid, $actor);
        $row = $this->objects->object($calendar->id, $stableUid . '.ics');
        $beforeTask = null;
        $plannedStatus = 'NEEDS-ACTION';
        $plannedPercent = 0;
        if ($row !== null) {
            $existing = $this->assertOwnedTask($row, $stableUid, $marker, $calendar, $uid);
            $this->policy->assertSimple($existing);
            $beforeTask = $this->documents->item($existing);
            $master = $this->documents->master($existing);
            $deadlineChanged = (string)($master->{self::INSTANCE} ?? '') !== (string)$contract['deadlineInstanceId']
                || $beforeTask['due'] !== $payload['due'];
            if (!$deadlineChanged) {
                $plannedStatus = $beforeTask['status'];
                $plannedPercent = $beforeTask['percentComplete'];
            }
        }
        $payload['status'] = $plannedStatus;
        $payload['percentComplete'] = $plannedPercent;
        return [
            'contractId' => $contractId,
            'revision' => $revision,
            'calendarId' => $calendar->id,
            'calendar' => $calendar->path,
            'calendarName' => $calendar->name,
            'calendarOwnerId' => $calendar->ownerId,
            'calendarOwnerPrincipal' => $calendar->ownerPrincipal,
            'calendarWritable' => $calendar->writable,
            'uid' => $stableUid,
            'deadlineInstanceId' => $contract['deadlineInstanceId'],
            'etag' => $row['etag'] ?? null,
            'beforeTask' => $beforeTask === null ? null : array_intersect_key($beforeTask, array_flip(['summary', 'description', 'due', 'categories', 'status', 'percentComplete'])),
            'task' => $payload,
        ];
    }

    /**
     * Apply exactly the inspected payload. expectedEtag=null means the URI was absent.
     * DAV PUT protects creation races; existing tasks are updated using their current ETag.
     * A caller must journal this identity before calling and reconcile with inspect() after
     * response loss; this method deliberately has no receipt store of its own.
     */
    public function upsert(
        int $contractId,
        int $revision,
        string $calendarPath,
        string $uid,
        string $actor,
        int $expectedCalendarId,
        ?string $expectedEtag,
    ): array {
        [$contract, $calendar, $stableUid, $marker, $payload] = $this->current($contractId, $revision, $calendarPath, $uid, $actor);
        if ($calendar->id !== $expectedCalendarId) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $row = $this->objects->object($calendar->id, $stableUid . '.ics');
        if (($row['etag'] ?? null) !== $expectedEtag) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }

        if ($row === null) {
            $after = $this->patch->create($payload, $this->time->now(), $stableUid);
            $master = $this->documents->master($after);
            $master->add(self::MARKER, $marker);
            $master->add(self::INSTANCE, (string)$contract['deadlineInstanceId']);
        } else {
            $before = $this->assertOwnedTask($row, $stableUid, $marker, $calendar, $uid);
            $this->policy->assertSimple($before);
            $master = $this->documents->master($before);
            $deadlineChanged = (string)($master->{self::INSTANCE} ?? '') !== (string)$contract['deadlineInstanceId']
                || $this->documents->item($before)['due'] !== $payload['due'];
            $after = $this->patch->patch($before, $payload, $this->time->now());
            $updated = $this->documents->master($after);
            if (isset($updated->{self::INSTANCE})) {
                $updated->{self::INSTANCE}->setValue((string)$contract['deadlineInstanceId']);
            } else {
                $updated->add(self::INSTANCE, (string)$contract['deadlineInstanceId']);
            }
            if ($deadlineChanged) {
                $updated->STATUS = 'NEEDS-ACTION';
                $updated->{'PERCENT-COMPLETE'} = 0;
                unset($updated->COMPLETED);
            }
        }

        return $this->writer->save([
            'calendar' => $calendar,
            'row' => $row,
            'after' => $after,
        ], $uid);
    }

    /**
     * Read-only replay reconciliation. It deliberately does not require the original contract
     * revision/deadline to remain current, but it does reauthorize ContractCheck and Tasks now.
     * @return array{matches:bool,task:?array<string,mixed>,etag:?string}
     */
    public function reconcile(
        int $contractId,
        string $calendarPath,
        int $expectedCalendarId,
        string $expectedDigest,
        string $uid,
        string $actor,
    ): array {
        $this->contracts->read($contractId, $uid);
        $calendar = $this->calendars->resolveWritable($uid, $calendarPath, 'VTODO');
        if ($calendar->id !== $expectedCalendarId) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $stableUid = self::stableUid($actor, $contractId);
        $marker = hash('sha256', $actor . "\0" . $contractId);
        $row = $this->objects->object($calendar->id, $stableUid . '.ics');
        if ($row === null) {
            return ['matches' => false, 'task' => null, 'etag' => null];
        }
        $calendarData = $this->assertOwnedTask($row, $stableUid, $marker, $calendar, $uid);
        $this->policy->assertSimple($calendarData);
        $item = $this->documents->item($calendarData);
        $master = $this->documents->master($calendarData);
        $matches = hash_equals($expectedDigest, self::taskDigest($item, (string)($master->{self::INSTANCE} ?? '')));
        return [
            'matches' => $matches,
            'task' => array_intersect_key($item, array_flip(['uid', 'summary', 'description', 'due', 'categories', 'status', 'percentComplete'])),
            'etag' => $row['etag'],
        ];
    }

    public static function taskDigest(array $task, string $deadlineInstanceId): string {
        $fields = ['uid', 'summary', 'description', 'due', 'categories', 'status', 'percentComplete'];
        $record = ['deadlineInstanceId' => $deadlineInstanceId];
        foreach ($fields as $field) {
            $record[$field] = $task[$field] ?? null;
        }
        return hash('sha256', json_encode($record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** Stable across contract revisions and deadline rollovers; ownership is the authenticated actor. */
    public static function stableUid(string $actor, int $contractId): string {
        return 'contract-renewal-' . hash('sha256', $actor . "\0" . $contractId) . '@mcp';
    }

    /** @return array{array<string,mixed>,Collection,string,string,array<string,mixed>} */
    private function current(int $contractId, int $revision, string $calendarPath, string $uid, string $actor): array {
        $contract = $this->contracts->read($contractId, $uid)['contract'];
        if ((int)($contract['revision'] ?? -1) !== $revision) {
            throw new ToolFailure('Contract revision changed; inspect it again before updating the renewal task.');
        }
        $deadline = $contract['deadline'] ?? null;
        if (($contract['status'] ?? null) !== 'active' || !is_array($deadline) || ($deadline['state'] ?? null) !== 'open'
            || !is_string($deadline['cancelBy'] ?? null)
            || preg_match('/^\d{4}-\d{2}-\d{2}$/', $deadline['cancelBy']) !== 1) {
            throw new ToolFailure('This contract has no current actionable renewal deadline for a task.');
        }
        $calendar = $this->calendars->resolveWritable($uid, $calendarPath, 'VTODO');
        $stableUid = self::stableUid($actor, $contractId);
        $deadlineInstanceId = $contract['deadlineInstanceId'] ?? null;
        if (!is_string($deadlineInstanceId) || preg_match('/^[a-f0-9]{64}$/D', $deadlineInstanceId) !== 1) {
            throw new ToolFailure('Contract renewal identity is unavailable.');
        }
        $marker = hash('sha256', $actor . "\0" . $contractId);
        $reference = trim((string)($contract['refNo'] ?? ''));
        $payload = [
            'calendar' => $calendarPath,
            'summary' => mb_substr('Review contract renewal: ' . (string)$contract['title'], 0, 1024),
            'description' => sprintf(
                'Review ContractCheck contract #%d (revision %d). Reference: %s. Re-read the contract before acting.',
                $contractId,
                $revision,
                $reference !== '' ? $reference : 'no reference',
            ),
            'due' => $deadline['cancelBy'],
            'categories' => ['contract-renewal'],
        ];
        return [$contract, $calendar, $stableUid, $marker, $payload];
    }

    private function assertOwnedTask(array $row, string $stableUid, string $marker, Collection $calendar, string $uid): VCalendar {
        if (($row['deleted'] ?? false) === true) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        $task = $this->documents->parse($row['data']);
        $master = $this->documents->master($task);
        if ((string)$master->UID !== $stableUid || (string)($master->{self::MARKER} ?? '') !== $marker) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        if (!$this->policy->visible($task, $calendar->ownedByOther($uid))) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $task;
    }
}
