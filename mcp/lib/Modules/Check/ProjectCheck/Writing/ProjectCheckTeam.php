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
use OCP\IDBConnection;
use OCP\IUserSession;

final class ProjectCheckTeam {
    public function __construct(
        private ProjectCheckAccess $access,
        private ProjectCheckNativeServices $native,
        private IDBConnection $db,
        private IUserSession $session,
    ) {}

    public function list(array $args, string $uid): array {
        $project = $this->access->project($uid, $args['projectId']);
        $items = ProjectCheckErrors::run(fn (): array => $this->native->projects()->getProjectTeam($args['projectId']));
        $after = $args['afterId'] ?? 0;
        $limit = $args['limit'] ?? 50;
        $rows = array_values(array_filter(array_map(self::record(...), $items), static fn (array $row): bool => $row['id'] > $after));
        usort($rows, static fn (array $a, array $b): int => $a['id'] <=> $b['id']);
        $page = array_slice($rows, 0, $limit);
        return [
            'projectId' => (int)$project->getId(),
            'items' => $page,
            'nextAfterId' => count($rows) > $limit ? $page[array_key_last($page)]['id'] : null,
        ];
    }

    public function snapshot(array $args, string $uid, bool $lock): array {
        $id = $args['projectId'];
        $project = $this->manager($id, $uid);
        $memberUid = trim($args['memberUserId']);
        if ($memberUid === '') {
            throw new \InvalidArgumentException('Choose a project team member.');
        }
        if ($lock) {
            $this->lock($id, $memberUid);
            $project = $this->manager($id, $uid);
        }
        if (!$project->isEditableState()) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $service = $this->native->projects();
        $member = ProjectCheckErrors::run(fn () => $service->getActiveProjectMember($id, $memberUid));
        $action = $args['action'];
        if ($action === 'add' && $member !== null) {
            throw new ToolFailure(ToolFailure::CONFLICT);
        }
        if ($action !== 'add' && $member === null) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $role = $args['role'] ?? null;
        $rate = $args['initialHourlyRate'] ?? null;
        if (($action === 'change_role' && $role === null) || ($action === 'remove' && $role !== null) || ($action !== 'add' && $rate !== null)) {
            throw new \InvalidArgumentException('Supply only the fields used for the selected membership change.');
        }
        if ($action === 'add' && $project->getCostRateMode() === 'project_member' && ($rate === null || $rate <= 0)) {
            throw new \InvalidArgumentException('An initial hourly rate is required in per-person pricing mode.');
        }
        return [
            'target' => ['projectId' => $id, 'projectName' => (string)$project->getName(), 'memberUserId' => $memberUid],
            'before' => $member === null ? ['active' => false] : self::record($member),
            'after' => [
                'action' => $action, 'active' => $action !== 'remove',
                'role' => $action === 'add' ? ($role ?? 'Member') : $role,
                'initialHourlyRate' => $rate, 'projectCostMode' => (string)$project->getCostRateMode(),
            ],
        ];
    }

    public function apply(array $plan, string $uid): array {
        return ProjectCheckErrors::run(function () use ($plan): array {
            $target = $plan['target'];
            $after = $plan['after'];
            $id = $target['projectId'];
            $memberUid = $target['memberUserId'];
            $service = $this->native->projects();
            if ($after['action'] === 'remove') {
                $service->removeTeamMember($id, $memberUid);
                return ['projectId' => $id, 'member' => ['id' => $plan['before']['id'], 'userId' => $memberUid, 'active' => false]];
            }
            $member = $after['action'] === 'add'
                ? $service->addTeamMember($id, $memberUid, $after['role'], $after['initialHourlyRate'])
                : $service->updateTeamMemberRole($id, $memberUid, $after['role']);
            return ['projectId' => $id, 'member' => self::record($member)];
        });
    }

    public function authorize(array $args, string $uid, array $refs): void {
        if (($refs['projectcheck_project_id'] ?? $args['projectId']) !== $args['projectId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->manager($args['projectId'], $uid);
    }

    public function references(array $result): array {
        return ['projectcheck_project_id' => $result['projectId'], 'projectcheck_membership_id' => $result['member']['id']];
    }

    private function manager(int $projectId, string $uid): object {
        $project = $this->access->project($uid, $projectId);
        if ($this->session->getUser()?->getUID() !== $uid || !$this->native->projects()->canUserManageMembers($uid, $projectId)) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        return $project;
    }

    private function lock(int $projectId, string $memberUid): void {
        $qb = $this->db->getQueryBuilder();
        $qb->update('pc_projects')->set('updated_at', $qb->createFunction('updated_at'))
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($projectId, \PDO::PARAM_INT)))->executeStatement();
        $qb = $this->db->getQueryBuilder();
        $qb->update('pc_project_members')->set('role', $qb->createFunction('role'))
            ->where($qb->expr()->eq('project_id', $qb->createNamedParameter($projectId, \PDO::PARAM_INT)))
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($memberUid)))->executeStatement();
    }

    private static function record(object $member): array {
        return [
            'id' => (int)$member->getId(),
            'userId' => (string)$member->getUserId(),
            'role' => (string)$member->getRole(),
            'active' => $member->isActiveMember(),
            'assignedAt' => $member->getAssignedAt()?->format(DATE_ATOM),
        ];
    }
}
