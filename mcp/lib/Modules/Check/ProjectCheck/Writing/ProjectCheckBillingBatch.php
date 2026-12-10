<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

/** Apply the native guarded transition to an exact set of entries in one project. */
final class ProjectCheckBillingBatch {
    public function __construct(private ProjectCheckBillingTransitions $entries) {}

    public function snapshot(array $args, string $uid, bool $lock): array {
        $plans = [];
        foreach ($this->sortedEntries($args) as $entry) {
            $plan = $this->entries->snapshot($entry + ['targetBillingStatus' => $args['targetBillingStatus']], $uid, $lock);
            if ($plan['target']['projectId'] !== $args['projectId']) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $plans[] = $plan;
        }
        return ['projectId' => $args['projectId'], 'targetBillingStatus' => $args['targetBillingStatus'], 'entries' => $plans];
    }

    public function apply(array $state, string $uid): array {
        $results = [];
        foreach ($state['entries'] as $entry) {
            $results[] = $this->entries->apply($entry, $uid)['timeEntry'];
        }
        return ['projectId' => $state['projectId'], 'timeEntries' => $results, 'cashEventCreated' => false];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        if (($refs['projectcheck_project_id'] ?? $args['projectId']) !== $args['projectId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        foreach ($this->sortedEntries($args) as $entry) {
            $id = $entry['timeEntryId'];
            $recorded = $refs['projectcheck_billing_time_entry_' . $id] ?? $id;
            if ($recorded !== $id) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
            $this->entries->authorize($entry, $uid, [
                'projectcheck_time_entry_id' => $recorded, 'projectcheck_project_id' => $args['projectId'],
            ]);
        }
    }

    public static function references(array $result): array {
        $refs = ['projectcheck_project_id' => $result['projectId']];
        foreach ($result['timeEntries'] as $entry) {
            $refs['projectcheck_billing_time_entry_' . $entry['id']] = $entry['id'];
        }
        return $refs;
    }

    public function publishCommitted(array $result, string $uid): void {
        foreach ($result['timeEntries'] ?? [] as $entry) {
            $this->entries->publishCommitted(['timeEntry' => $entry, 'operation' => $result['operation'] ?? null], $uid);
        }
    }

    private function sortedEntries(array $args): array {
        $selected = [];
        foreach ($args['entries'] as $entry) {
            $id = $entry['timeEntryId'];
            if (isset($selected[$id])) {
                throw new \InvalidArgumentException('Choose each time entry once.');
            }
            $selected[$id] = $entry;
        }
        ksort($selected, SORT_NUMERIC);
        return $selected;
    }
}
