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
        return ['target' => ['customerId' => (int)$customer->getId(), 'customerName' => (string)$customer->getName()], 'after' => $this->clientCreateFields($arguments, (int)$customer->getId())];
    }

    /** Build the native project payload once the chosen customer identity is known. */
    public function clientCreateFields(array $arguments, ?int $customerId = null): array {
        $name = trim((string)$arguments['name']);
        if ($name === '') { throw new \InvalidArgumentException('Project name is required.'); }
        $after = [
            'name' => $name,
            'short_description' => $arguments['description'] ?? '',
            'detailed_description' => $arguments['detailedDescription'] ?? '',
        ];
        if ($customerId !== null) { $after['customer_id'] = $customerId; }
        $after += ['project_type' => 'client', 'status' => 'Active'];
        foreach (['totalBudget' => 'total_budget', 'hourlyRate' => 'hourly_rate', 'costRateMode' => 'cost_rate_mode'] as $input => $field) {
            if (array_key_exists($input, $arguments)) { $after[$field] = $arguments[$input]; }
        }
        return $after;
    }

    public function internalSnapshot(array $arguments, string $uid, bool $lock): array {
        $this->access->requireInternalProjectCreator($uid);
        $name = trim($arguments['name']);
        if ($name === '') {
            throw new \InvalidArgumentException('Project name is required.');
        }
        return ['target' => ['projectType' => 'internal'], 'after' => [
            'name' => $name,
            'short_description' => $arguments['description'] ?? '',
            'detailed_description' => $arguments['detailedDescription'] ?? '',
            'customer_id' => null,
            'project_type' => 'internal',
            'status' => 'Active',
        ]];
    }

    public function internalAuthorize(array $arguments, string $uid, array $refs): void {
        $this->access->requireInternalProjectCreator($uid);
        if (isset($refs['projectcheck_project_id'])) {
            $this->access->project($uid, $refs['projectcheck_project_id']);
        }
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

    public function updateSnapshot(array $arguments, string $uid, bool $lock): array {
        $projectId = (int)$arguments['projectId'];
        $project = $this->access->requireProjectEditor($uid, $projectId);
        if ($lock) {
            $query = $this->db->getQueryBuilder();
            // The no-op update locks the native row before the authorized snapshot is re-read.
            $query->update('pc_projects')->set('updated_at', $query->createFunction('updated_at'))
                ->where($query->expr()->eq('id', $query->createNamedParameter($projectId, \PDO::PARAM_INT)))
                ->executeStatement();
            $project = $this->access->requireProjectEditor($uid, $projectId);
        }

        $after = [];
        $fields = [
            'name' => 'name',
            'description' => 'short_description',
            'detailedDescription' => 'detailed_description',
            'priority' => 'priority',
            'startDate' => 'start_date',
            'endDate' => 'end_date',
            'tags' => 'tags',
        ];
        foreach ($fields as $input => $field) {
            if (array_key_exists($input, $arguments)) {
                $value = $input === 'name' ? trim((string)$arguments[$input]) : $arguments[$input];
                if (in_array($input, ['description', 'detailedDescription', 'tags'], true) && trim((string)$value) === '') {
                    throw new \InvalidArgumentException('ProjectCheck does not accept a blank value for this field through its partial update API.');
                }
                if (in_array($input, ['startDate', 'endDate'], true) && !self::isIsoCivilDate((string)$value)) {
                    throw new \InvalidArgumentException('Project dates must be valid calendar dates in YYYY-MM-DD format.');
                }
                $after[$field] = $value;
            }
        }
        $customer = null;
        if (array_key_exists('customerId', $arguments)) {
            $customer = $this->access->requireVisibleCustomer($uid, (int)$arguments['customerId']);
            $after['customer_id'] = (int)$customer->getId();
        }
        if ($after === []) {
            throw new \InvalidArgumentException('Provide at least one supported project field to update.');
        }
        if (isset($after['name']) && $after['name'] === '') {
            throw new \InvalidArgumentException('Project name is required.');
        }
        $startDate = $after['start_date'] ?? $project->getStartDate()?->format('Y-m-d');
        $endDate = $after['end_date'] ?? $project->getEndDate()?->format('Y-m-d');
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            throw new \InvalidArgumentException('Project endDate must be on or after startDate.');
        }
        $currentCustomerId = (int)$project->getCustomerId();
        if ($customer === null && $currentCustomerId < 1 && ((string)$project->getProjectType() !== 'internal' || !$this->native->supportsProjectDetails())) {
            throw new \InvalidArgumentException('Choose an existing customer to edit a project without a customer.');
        }
        return [
            'target' => [
                'id' => (int)$project->getId(),
                'name' => (string)$project->getName(),
                'revision' => $project->getUpdatedAt()?->format(DATE_ATOM),
                'newCustomerName' => $customer === null ? null : (string)$customer->getName(),
            ],
            'before' => [
                'name' => (string)$project->getName(),
                'short_description' => (string)$project->getShortDescription(),
                'detailed_description' => (string)$project->getDetailedDescription(),
                'customer_id' => $currentCustomerId > 0 ? $currentCustomerId : null,
                'priority' => (string)$project->getPriority(),
                'start_date' => $project->getStartDate()?->format('Y-m-d'),
                'end_date' => $project->getEndDate()?->format('Y-m-d'),
                'tags' => (string)$project->getTags(),
            ],
            'after' => $after,
        ];
    }

    public function update(array $state, string $uid): array {
        $projectId = (int)$state['target']['id'];
        $project = ProjectCheckErrors::run(fn () => $this->native->projects()->updateProject($projectId, $state['after']));
        return ['project' => ProjectCheckRecords::project($project)];
    }

    public function updateAuthorize(array $arguments, string $uid, array $refs): void {
        $projectId = (int)($refs['projectcheck_project_id'] ?? $arguments['projectId']);
        if ($projectId !== (int)$arguments['projectId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->requireProjectEditor($uid, $projectId);
        if (array_key_exists('customerId', $arguments)) {
            $this->access->requireVisibleCustomer($uid, (int)$arguments['customerId']);
        }
    }

    private static function isIsoCivilDate(string $value): bool {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches)) {
            return false;
        }
        return checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1]);
    }
}
