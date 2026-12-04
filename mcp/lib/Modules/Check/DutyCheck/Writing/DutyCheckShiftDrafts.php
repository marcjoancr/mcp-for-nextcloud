<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DutyCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\DutyCheck\Access\DutyCheckAccess;
use OCA\Mcp\Modules\Check\DutyCheck\Integration\DutyCheckNativeServices;

/** Adds an assignment only to an open (unpublished) native roster period. */
final class DutyCheckShiftDrafts {
    public function __construct(private DutyCheckAccess $access, private DutyCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->authorize($arguments, $uid, []);
        $period = $this->period((int)$arguments['periodId'], $uid);
        return [
            'period' => ['id' => (int)$period['id'], 'startDate' => (string)$period['startDate'],
                'endDate' => (string)$period['endDate'], 'status' => (string)$period['status']],
            'assignment' => [
                'periodId' => (int)$arguments['periodId'],
                'employeeId' => (int)$arguments['employeeId'],
                'locationId' => (int)$arguments['locationId'],
                'dutyDate' => $arguments['dutyDate'],
                'startTime' => $arguments['startTime'],
                'endTime' => $arguments['endTime'],
                'breakMinutes' => $arguments['breakMinutes'] ?? null,
                'note' => trim($arguments['note'] ?? ''),
            ],
        ];
    }

    public function apply(array $state, string $uid): array {
        $assignment = $state['assignment'];
        $payload = $assignment;
        if ($payload['breakMinutes'] === null) {
            unset($payload['breakMinutes']);
        }
        $result = $this->native->roster()->createAssignment($payload, $uid, false, false, true, false);
        $id = (int)($result['createdAssignmentId'] ?? 0);
        if ($id < 1) {
            throw new \LogicException('DutyCheck did not return a valid assignment ID.');
        }
        return ['assignment' => [
            'id' => $id,
            'periodId' => $assignment['periodId'],
            'employeeId' => $assignment['employeeId'],
            'locationId' => $assignment['locationId'],
            'dutyDate' => $assignment['dutyDate'],
            'startTime' => $assignment['startTime'],
            'endTime' => $assignment['endTime'],
            'status' => 'draft',
        ]];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertPlanningAccess($uid);
        try {
            $this->native->roster()->assertPeriodCompanyAccess($uid, $arguments['periodId'], 'PERIOD_NOT_FOUND');
            $this->native->plannerLocations()->assertCanPlanLocationOr($uid, $arguments['locationId'], 'LOCATION_NOT_FOUND');
            if (isset($privateRefs['dutycheck_assignment_id'])) {
                $assignment = $this->native->roster()->peekAssignment($privateRefs['dutycheck_assignment_id'], $uid);
                if ($assignment['periodId'] !== $arguments['periodId'] || $assignment['locationId'] !== $arguments['locationId']) {
                    throw new ToolFailure(ToolFailure::NOT_FOUND);
                }
            }
        } catch (\InvalidArgumentException $exception) {
            if (!in_array($exception->getMessage(), ['PERIOD_NOT_FOUND', 'LOCATION_NOT_FOUND', 'ASSIGNMENT_NOT_FOUND'], true)) {
                throw $exception;
            }
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        return ['dutycheck_assignment_id' => $result['assignment']['id']];
    }

    private function period(int $periodId, string $uid): array {
        foreach ($this->native->roster()->listPeriods($uid) as $period) {
            if ((int)($period['id'] ?? 0) !== $periodId) {
                continue;
            }
            if (($period['status'] ?? null) !== 'open') {
                throw new \InvalidArgumentException('DutyCheck only accepts draft assignments in an open roster period.');
            }
            return $period;
        }
        throw new ToolFailure(ToolFailure::NOT_FOUND);
    }
}
