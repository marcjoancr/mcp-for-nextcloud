<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Writing;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckErrors;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\Presentation\ProjectCheckRecords;

final class ProjectCheckTimeEntries {
    /** @param Closure(int, string):void $lockEntry */
    public function __construct(
        private ProjectCheckAccess $access,
        private ProjectCheckNativeServices $native,
        private Closure $lockEntry,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $project = $this->access->addTimeEntryProject($uid, $arguments['projectId']);
        if (!$project->allowsTimeTracking()) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }

        $hours = (float)$arguments['hours'];
        if ($hours < 0.01 || $hours > 24 || round($hours, 2) !== $hours) {
            throw new \InvalidArgumentException('Use between 0.01 and 24 hours with up to two decimal places.');
        }
        $after = [
            'projectId' => (int)$project->getId(),
            'date' => $arguments['date'],
            'hours' => $hours,
            'description' => $arguments['description'] ?? '',
        ];
        $payload = [
            'project_id' => $after['projectId'],
            'date' => $after['date'],
            'hours' => $after['hours'],
            'description' => $after['description'],
        ];

        ProjectCheckErrors::run(function () use ($payload): void {
            $validation = $this->native->timeEntries()->validateTimeEntryDataDetailed($payload);
            if (($validation['errors'] ?? []) !== []) {
                throw new \InvalidArgumentException('Invalid time entry');
            }
        });

        return [
            'target' => [
                'projectId' => $after['projectId'],
                'projectName' => (string)$project->getName(),
            ],
            'after' => $after,
        ];
    }

    public function updateSnapshot(array $arguments, string $uid, bool $lock): array {
        $id = (int)($arguments['timeEntryId'] ?? 0);
        if ($id < 1) {
            throw new \InvalidArgumentException('A valid timeEntryId is required.');
        }
        $this->access->assertAppAccess($uid);
        if ($lock) {
            ($this->lockEntry)($id, $uid);
        }
        $entry = ProjectCheckErrors::run(fn () => $this->native->timeEntries()->getTimeEntry($id));
        if ($entry === null || (string)$entry->getUserId() !== $uid) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (in_array((string)$entry->getBillingStatus(), ['invoiced', 'paid'], true)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }

        $changes = [];
        if (array_key_exists('date', $arguments)) {
            $changes['date'] = $arguments['date'];
        }
        if (array_key_exists('hours', $arguments)) {
            $hours = (float)$arguments['hours'];
            if ($hours < 0.01 || $hours > 24 || round($hours, 2) !== $hours) {
                throw new \InvalidArgumentException('Use between 0.01 and 24 hours with up to two decimal places.');
            }
            $changes['hours'] = $hours;
        }
        if (array_key_exists('description', $arguments)) {
            $changes['description'] = $arguments['description'];
        }
        if ($changes === []) {
            throw new \InvalidArgumentException('Provide at least one of date, hours, or description.');
        }

        $before = ProjectCheckRecords::ownTimeEntry($entry);
        $after = $before;
        foreach ($changes as $field => $value) {
            $after[$field] = $value;
        }
        $payload = ['project_id' => $before['projectId'], 'date' => $after['date'], 'hours' => $after['hours'], 'description' => $after['description']];
        ProjectCheckErrors::run(function () use ($payload): void {
            $validation = $this->native->timeEntries()->validateTimeEntryDataDetailed($payload);
            if (($validation['errors'] ?? []) !== []) {
                throw new \InvalidArgumentException('Invalid time entry');
            }
        });

        return [
            'target' => ['timeEntryId' => $id, 'projectId' => $before['projectId']],
            'before' => array_intersect_key($before, $changes),
            'after' => array_intersect_key($after, $changes),
        ];
    }

    public function applyUpdate(array $state, string $uid): array {
        $payload = [];
        foreach ($state['after'] as $field => $value) {
            $payload[$field] = $value;
        }
        $entry = ProjectCheckErrors::run(fn () => $this->native->timeEntries()->updateTimeEntry($state['target']['timeEntryId'], $payload, $uid));
        return ['timeEntry' => ProjectCheckRecords::ownTimeEntry($entry)];
    }

    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        $payload = [
            'project_id' => $after['projectId'],
            'date' => $after['date'],
            'hours' => $after['hours'],
            'description' => $after['description'],
        ];
        $entry = ProjectCheckErrors::run(fn () => $this->native->timeEntries()->createTimeEntry($payload, $uid));
        return ['timeEntry' => ProjectCheckRecords::ownTimeEntry($entry)];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        if (isset($arguments['timeEntryId'])) {
            $this->access->assertAppAccess($uid);
            $entryId = $privateRefs['projectcheck_time_entry_id'] ?? $arguments['timeEntryId'];
            $entry = ProjectCheckErrors::run(fn () => $this->native->timeEntries()->getTimeEntry($entryId));
            if ($entry === null || (string)$entry->getUserId() !== $uid || (int)$entry->getId() !== (int)$arguments['timeEntryId']
                || (isset($privateRefs['projectcheck_project_id']) && (int)$entry->getProjectId() !== $privateRefs['projectcheck_project_id'])) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            return;
        }
        $projectId = $privateRefs['projectcheck_project_id'] ?? $arguments['projectId'];
        $this->access->addTimeEntryProject($uid, $projectId);

        if (isset($privateRefs['projectcheck_time_entry_id'])) {
            $entry = ProjectCheckErrors::run(fn () => $this->native->timeEntries()->getTimeEntry($privateRefs['projectcheck_time_entry_id']));
            if ($entry === null || (string)$entry->getUserId() !== $uid || (int)$entry->getProjectId() !== $projectId) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        $id = $result['timeEntry']['id'] ?? null;
        $projectId = $result['timeEntry']['projectId'] ?? null;
        if (!is_int($id) || $id < 1 || !is_int($projectId) || $projectId < 1) {
            throw new \LogicException('ProjectCheck did not return valid time entry references.');
        }

        return [
            'projectcheck_project_id' => $projectId,
            'projectcheck_time_entry_id' => $id,
        ];
    }
}
