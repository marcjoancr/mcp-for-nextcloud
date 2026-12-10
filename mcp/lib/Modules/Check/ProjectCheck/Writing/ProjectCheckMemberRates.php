<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckErrors;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** Manager-scoped adapter for ProjectCheck's append-only dated member-rate history. */
final class ProjectCheckMemberRates {
    public function __construct(
        private ProjectCheckAccess $access,
        private ProjectCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function read(array $arguments, string $uid): array {
        $projectId = (int)$arguments['projectId'];
        $memberUid = trim((string)$arguments['memberUserId']);
        if ($memberUid === '') { throw new \InvalidArgumentException('Choose a project team member.'); }
        [$project, $service] = $this->requireManager($uid, $projectId);
        $rates = ProjectCheckErrors::run(fn (): array => $service->listRatesForMember($projectId, $memberUid));
        return [
            'project' => ['id' => (int)$project->getId(), 'name' => (string)$project->getName()],
            'memberUserId' => $memberUid,
            'rates' => array_map(self::rateRecord(...), $rates),
        ];
    }

    /** @return array{target:array<string,mixed>,before:array<string,mixed>,after:array<string,mixed>} */
    public function appendSnapshot(array $arguments, string $uid, bool $lock): array {
        $projectId = (int)$arguments['projectId'];
        $memberUid = trim((string)$arguments['memberUserId']);
        if ($memberUid === '') { throw new \InvalidArgumentException('Choose a project team member.'); }
        [$project, $service] = $this->requireManager($uid, $projectId);
        if ($lock) {
            $this->lockProject($projectId);
            [$project, $service] = $this->requireManager($uid, $projectId);
        }
        if (!$project->isEditableState()) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        if ((string)$project->getCostRateMode() !== 'project_member') {
            throw new \InvalidArgumentException('ProjectCheck member rate history requires project_member pricing mode.');
        }
        if (!$service->isActiveTeamMember($projectId, $memberUid)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }

        $effectiveFrom = self::civilDate((string)$arguments['effectiveFrom']);
        if ($effectiveFrom > gmdate('Y-m-d')) {
            throw new \InvalidArgumentException('Effective-from date cannot be in the future.');
        }
        $hourlyRate = self::normaliseRate($arguments['hourlyRate']);
        $rates = ProjectCheckErrors::run(fn (): array => $service->listRatesForMember($projectId, $memberUid));
        $records = array_map(self::rateRecord(...), $rates);
        foreach ($records as $rate) {
            if ($rate['effectiveFrom'] === $effectiveFrom) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
        }
        $afterRates = $records;
        $afterRates[] = [
            'id' => null,
            'projectId' => $projectId,
            'memberUserId' => $memberUid,
            'hourlyRate' => $hourlyRate,
            'effectiveFrom' => $effectiveFrom,
            'createdBy' => $uid,
            'createdAt' => null,
        ];
        usort($afterRates, static fn (array $a, array $b): int => strcmp($b['effectiveFrom'], $a['effectiveFrom']) ?: ((int)($b['id'] ?? 0) <=> (int)($a['id'] ?? 0)));

        return [
            'target' => ['projectId' => $projectId, 'projectName' => (string)$project->getName(), 'memberUserId' => $memberUid],
            'before' => ['rates' => $records],
            'after' => ['effectiveFrom' => $effectiveFrom, 'hourlyRate' => $hourlyRate, 'rates' => $afterRates],
        ];
    }

    public function append(array $state, string $uid): array {
        $projectId = (int)$state['target']['projectId'];
        $memberUid = (string)$state['target']['memberUserId'];
        $effectiveFrom = (string)$state['after']['effectiveFrom'];
        $hourlyRate = (float)$state['after']['hourlyRate'];
        ProjectCheckErrors::run(fn () => $this->native->projects()->appendTeamMemberRate(
            $projectId, $memberUid, $hourlyRate, $effectiveFrom, $uid,
        ));

        $current = ProjectCheckErrors::run(fn (): array => $this->native->memberHourlyRates()->listRatesForMember($projectId, $memberUid));
        foreach ($current as $rate) {
            if ($rate->getEffectiveFrom()->format('Y-m-d') === $effectiveFrom
                && self::nativeRateString($rate->getHourlyRate()) === $state['after']['hourlyRate']) {
                return ['rate' => self::rateRecord($rate)];
            }
        }
        throw new \LogicException('ProjectCheck appended a member rate but did not return the saved native row.');
    }

    public function authorize(array $arguments, string $uid, array $refs): void {
        $projectId = (int)($refs['projectcheck_project_id'] ?? $arguments['projectId']);
        if ($projectId !== (int)$arguments['projectId']) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
        [$project, $service] = $this->requireManager($uid, $projectId);
        unset($project);
        $memberUid = (string)$arguments['memberUserId'];
        if (!isset($refs['projectcheck_member_rate_id']) && !$service->isActiveTeamMember($projectId, $memberUid)) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        if (isset($refs['projectcheck_member_rate_id'])) {
            $rates = ProjectCheckErrors::run(fn (): array => $this->native->memberHourlyRates()->listRatesForMember($projectId, $memberUid));
            foreach ($rates as $rate) {
                if ((int)$rate->getId() === $refs['projectcheck_member_rate_id']
                    && $rate->getEffectiveFrom()->format('Y-m-d') === self::civilDate((string)$arguments['effectiveFrom'])
                    && self::nativeRateString($rate->getHourlyRate()) === self::normaliseRate($arguments['hourlyRate'])) { return; }
            }
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        $rateId = $result['rate']['id'] ?? null;
        $projectId = $result['rate']['projectId'] ?? null;
        if (!is_int($rateId) || $rateId < 1 || !is_int($projectId) || $projectId < 1) {
            throw new \LogicException('ProjectCheck returned an invalid member-rate identity.');
        }
        return ['projectcheck_project_id' => $projectId, 'projectcheck_member_rate_id' => $rateId];
    }

    private function requireManager(string $uid, int $projectId): array {
        $project = $this->access->project($uid, $projectId);
        if (!$this->native->projects()->canUserManageMembers($uid, $projectId)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return [$project, $this->native->memberHourlyRates()];
    }

    private function lockProject(int $projectId): void {
        $query = $this->db->getQueryBuilder();
        // Nextcloud-supported no-op UPDATE takes a row lock inside CheckLocalWrite's transaction.
        $query->update('pc_projects')->set('updated_at', $query->createFunction('updated_at'))
            ->where($query->expr()->eq('id', $query->createNamedParameter($projectId, IQueryBuilder::PARAM_INT)))
            ->executeStatement();
    }

    private static function rateRecord(object $rate): array {
        return [
            'id' => (int)$rate->getId(),
            'projectId' => (int)$rate->getProjectId(),
            'memberUserId' => (string)$rate->getUserId(),
            'hourlyRate' => self::nativeRateString($rate->getHourlyRate()),
            'effectiveFrom' => $rate->getEffectiveFrom()->format('Y-m-d'),
            'createdBy' => (string)$rate->getCreatedBy(),
            'createdAt' => $rate->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    private static function nativeRateString(mixed $value): string {
        $money = 'OCA\\ProjectCheck\\Util\\Money';
        return $money::normalize($value, 2);
    }

    private static function normaliseRate(mixed $value): string {
        if (!is_int($value) && !is_float($value)) { throw new \InvalidArgumentException('Hourly rate must be a positive number.'); }
        if (!is_finite((float)$value) || (float)$value <= 0) { throw new \InvalidArgumentException('Hourly rate must be a positive number.'); }
        $normalized = self::nativeRateString($value);
        if ((float)$normalized <= 0) { throw new \InvalidArgumentException('Hourly rate must round to at least 0.01.'); }
        if ((float)$normalized > 99999999.99) { throw new \InvalidArgumentException('Hourly rate exceeds ProjectCheck native storage range.'); }
        return $normalized;
    }

    private static function civilDate(string $value): string {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches)
            || !checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1])) {
            throw new \InvalidArgumentException('Effective-from date must be a valid YYYY-MM-DD date.');
        }
        return $value;
    }
}
