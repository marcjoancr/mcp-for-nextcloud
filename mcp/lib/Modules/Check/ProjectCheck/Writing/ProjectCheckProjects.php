<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Writing;

use OCA\Mcp\L10n\Translator;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckErrors;
use OCA\Mcp\Modules\Check\ProjectCheck\Presentation\ProjectCheckRecords;
use OCP\IDBConnection;

final class ProjectCheckProjects {
    public function __construct(private ProjectCheckAccess $access, private ProjectCheckNativeServices $native, private IDBConnection $db) {}

    public function createSnapshot(array $arguments, string $uid, bool $lock): array {
        $customer = $this->access->requireProjectCreator($uid, $arguments['customerId']);
        $name = trim($arguments['name']);
        if ($name === '') { throw new \InvalidArgumentException('Project name is required.'); }
        $after = [
            'name' => $name,
            'short_description' => $arguments['description'] ?? '',
            'detailed_description' => $arguments['detailedDescription'] ?? '',
            'customer_id' => (int)$customer->getId(),
            'project_type' => 'client',
            'status' => 'Active',
        ];
        foreach (['totalBudget' => 'total_budget', 'hourlyRate' => 'hourly_rate', 'costRateMode' => 'cost_rate_mode'] as $input => $field) {
            if (array_key_exists($input, $arguments)) { $after[$field] = $arguments[$input]; }
        }
        return ['target' => ['customerId' => (int)$customer->getId(), 'customerName' => (string)$customer->getName()], 'after' => $after];
    }

    public function create(array $state, string $uid): array {
        $project = ProjectCheckErrors::run(fn () => $this->native->projects()->createProject($state['after']));
        return ['project' => ProjectCheckRecords::projectSummary($project)];
    }

    public function createAuthorize(array $arguments, string $uid, array $refs): void {
        $this->access->requireProjectCreator($uid, $arguments['customerId']);
        if (isset($refs['projectcheck_project_id'])) {
            $this->access->project($uid, $refs['projectcheck_project_id']);
        }
    }

    public function statusSnapshot(array $arguments, string $uid, bool $lock): array {
        $project = $this->access->requireStatusChanger($uid, $arguments['projectId']);
        if ($lock) {
            $row = $this->db->executeQuery(
                'SELECT status FROM *PREFIX*pc_projects WHERE id = ? FOR UPDATE',
                [$arguments['projectId']],
            )->fetch();
            if (!$row) { throw new ToolFailure(ToolFailure::NOT_FOUND); }
            $project = $this->access->requireStatusChanger($uid, $arguments['projectId']);
            if ((string)($row['status'] ?? '') !== (string)$project->getStatus()) {
                throw new ToolFailure(ToolFailure::CONFLICT);
            }
        }
        $status = trim($arguments['status']);
        $allowed = $this->native->projects()->getAllowedStatusTargets((string)$project->getStatus());
        if (!in_array($status, $allowed, true)) {
            throw new ToolFailure(Translator::t(
                'ProjectCheck does not allow the status transition from %s to %s.',
                [(string)$project->getStatus(), $status],
            ));
        }
        return ['target' => ['id' => (int)$project->getId(), 'name' => (string)$project->getName()], 'before' => ['status' => (string)$project->getStatus()], 'after' => ['status' => $status]];
    }

    public function changeStatus(array $state, string $uid): array {
        $project = ProjectCheckErrors::run(fn () => $this->native->projects()->changeProjectStatus($state['target']['id'], $state['after']['status']));
        return ['project' => ProjectCheckRecords::projectSummary($project)];
    }

    public function statusAuthorize(array $arguments, string $uid, array $refs): void {
        if ($refs === []) {
            $this->access->requireStatusChanger($uid, $arguments['projectId']);
            return;
        }

        $id = $refs['projectcheck_project_id'] ?? null;
        if (!is_int($id) || $id !== $arguments['projectId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->requireStatusReceiptAuthorizer($uid, $id);
    }

    public function references(array $result): array {
        $id = $result['project']['id'] ?? null;
        if (!is_int($id) || $id < 1) { throw new \LogicException('ProjectCheck returned an invalid project identity.'); }
        return ['projectcheck_project_id' => $id];
    }

    public function budgetSnapshot(array $arguments, string $uid, bool $lock): array {
        $project = $this->access->requireProjectEditor($uid, (int)$arguments['projectId']);
        $after = [];
        foreach (['totalBudget' => 'total_budget', 'hourlyRate' => 'hourly_rate', 'costRateMode' => 'cost_rate_mode'] as $input => $field) {
            if (array_key_exists($input, $arguments)) { $after[$field] = $arguments[$input]; }
        }
        if ($after === []) { throw new \InvalidArgumentException('At least one budget field is required.'); }
        return [
            'target' => ['id' => (int)$project->getId(), 'name' => (string)$project->getName()],
            'before' => [
                'total_budget' => (float)$project->getTotalBudget(),
                'hourly_rate' => (float)$project->getHourlyRate(),
                'cost_rate_mode' => (string)$project->getCostRateMode(),
            ],
            'after' => $after,
        ];
    }

    public function updateBudget(array $state, string $uid): array {
        $project = ProjectCheckErrors::run(fn () => $this->native->projects()->updateProject($state['target']['id'], $state['after']));
        return ['project' => ProjectCheckRecords::projectSummary($project), 'budget' => ProjectCheckRecords::budget($this->native->budgets()->getProjectBudgetInfo($project, $uid))];
    }

    public function budgetAuthorize(array $arguments, string $uid, array $refs): void {
        $id = (int)($refs['projectcheck_project_id'] ?? $arguments['projectId']);
        $this->access->requireProjectEditor($uid, $id);
    }
}
