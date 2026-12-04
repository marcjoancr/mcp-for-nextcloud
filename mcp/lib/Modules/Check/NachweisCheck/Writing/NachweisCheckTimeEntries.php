<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Writing;

use DateTimeImmutable;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\NachweisCheck\Access\NachweisCheckAccess;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckErrors;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckNativeServices;

final class NachweisCheckTimeEntries {
    public function __construct(private NachweisCheckAccess $access, private NachweisCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $projectId = $arguments['projectId'];
        $packageId = $arguments['workPackageId'];
        $this->authorize($arguments, $uid, []);
        return NachweisCheckErrors::run(function () use ($arguments, $projectId, $packageId): array {
            $project = $this->native->projects()->getOrFail($projectId);
            $service = $this->native->bookingPackages();
            $package = $service->getOrFail($projectId, $packageId);
            $service->requireBookable($package);

            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $arguments['date']);
            if ($date === false || $date->format('Y-m-d') !== $arguments['date']) {
                throw new \InvalidArgumentException('Use a valid YYYY-MM-DD work date.');
            }

            return [
                'project' => ['id' => $projectId, 'name' => (string)$project->getName()],
                'workPackage' => ['id' => $packageId, 'title' => (string)$package->getTitle()],
                'after' => ['date' => $arguments['date'], 'minutes' => $arguments['minutes'], 'note' => trim($arguments['note'] ?? '')],
            ];
        });
    }

    public function apply(array $state, string $uid): array {
        return NachweisCheckErrors::run(function () use ($state, $uid): array {
            $project = $state['project']['id'];
            $package = $state['workPackage']['id'];
            $entry = $this->native->timeEntries()->create(
                $project, $package, $uid, $state['after']['date'], $state['after']['minutes'],
                $state['after']['note'], null, $uid,
            );
            $id = (int)$entry->getId();
            if ($id < 1 || $entry->getUid() !== $uid || (int)$entry->getApId() !== $package) {
                throw new \LogicException('NachweisCheck returned an unexpected time entry.');
            }
            return ['timeEntry' => [
                'id' => $id,
                'projectId' => $project,
                'workPackageId' => $package,
                'date' => $entry->getEntryDate()->format('Y-m-d'),
                'minutes' => (int)$entry->getMinutes(),
            ]];
        });
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $projectId = $arguments['projectId'];
        $this->access->assertAppAccess($uid);
        NachweisCheckErrors::run(function () use ($arguments, $uid, $privateRefs, $projectId): void {
            $this->native->permissions()->requireBook($projectId, $uid);
            if ($this->native->projectMembers()->findByProjectAndUid($projectId, $uid) === null) {
                throw new ToolFailure(ToolFailure::FORBIDDEN);
            }
            if (isset($privateRefs['nachweischeck_time_entry_id'])) {
                $entry = $this->native->timeEntries()->getOrFail($projectId, $privateRefs['nachweischeck_time_entry_id']);
                if ($entry->getUid() !== $uid || (int)$entry->getApId() !== $arguments['workPackageId']) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        });
    }

    public function references(array $result): array {
        return ['nachweischeck_time_entry_id' => $result['timeEntry']['id']];
    }
}
