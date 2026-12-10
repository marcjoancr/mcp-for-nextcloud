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

/** Creates a real ProjectCheck customer when requested, then a linked client project in the CheckLocalWrite transaction. */
final class ProjectCheckCustomerProjectOnboarding {
    public function __construct(
        private ProjectCheckAccess $access,
        private ProjectCheckCustomers $customers,
        private ProjectCheckProjects $projects,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $hasExisting = array_key_exists('customerId', $arguments);
        $hasNewName = array_key_exists('newCustomerName', $arguments);
        if ($hasExisting === $hasNewName) {
            throw new \InvalidArgumentException('Choose exactly one of customerId or newCustomerName.');
        }
        $this->access->requireProjectCreatorRole($uid);
        $projectArgs = $arguments;
        $projectArgs['name'] = $arguments['projectName'];

        if ($hasExisting) {
            if (array_intersect_key($arguments, array_fill_keys(['email', 'phone', 'address', 'contactPerson'], true)) !== []) {
                throw new \InvalidArgumentException('Contact fields apply only when creating a customer.');
            }
            $projectState = $this->projects->createSnapshot($projectArgs, $uid, $lock);
            return [
                'target' => ['customer' => ['mode' => 'existing', 'id' => $projectState['target']['customerId'], 'name' => $projectState['target']['customerName']]],
                'projectAfter' => $projectState['after'],
            ];
        }

        $customerArgs = ['name' => $arguments['newCustomerName']];
        foreach (['email', 'phone', 'address', 'contactPerson'] as $field) {
            if (array_key_exists($field, $arguments)) { $customerArgs[$field] = $arguments[$field]; }
        }
        $customerState = $this->customers->snapshot($customerArgs, $uid, $lock);
        $newCustomerName = $customerState['after']['name'];
        return [
            'target' => ['customer' => ['mode' => 'new', 'name' => $newCustomerName]],
            'customerAfter' => $customerState['after'],
            // The customer ID is intentionally absent until the native insert runs.
            'projectAfter' => $this->projects->clientCreateFields($projectArgs),
        ];
    }

    public function create(array $state, string $uid): array {
        $customer = $state['target']['customer'];
        if ($customer['mode'] === 'new') {
            $createdCustomer = $this->customers->create(['after' => $state['customerAfter']], $uid)['customer'];
            $customerId = (int)$createdCustomer['id'];
            $customerName = (string)$createdCustomer['name'];
            $projectAfter = $state['projectAfter'];
            $projectAfter['customer_id'] = $customerId;
            $project = $this->projects->create(['after' => $projectAfter], $uid)['project'];
            return ['customer' => ['id' => $customerId, 'name' => $customerName, 'created' => true], 'project' => $project];
        }

        $project = $this->projects->create(['after' => $state['projectAfter']], $uid)['project'];
        return ['customer' => ['id' => (int)$customer['id'], 'name' => (string)$customer['name'], 'created' => false], 'project' => $project];
    }

    /** Recheck both native capabilities and prove receipt IDs still describe the linked pair. */
    public function authorize(array $arguments, string $uid, array $refs): void {
        $hasExisting = array_key_exists('customerId', $arguments);
        $hasNewName = array_key_exists('newCustomerName', $arguments);
        if ($hasExisting === $hasNewName) {
            throw new \InvalidArgumentException('Choose exactly one of customerId or newCustomerName.');
        }
        $this->access->requireProjectCreatorRole($uid);
        if ($hasNewName) {
            $this->access->requireCustomerCreator($uid);
        } else {
            $this->access->requireVisibleCustomer($uid, (int)$arguments['customerId']);
        }

        if ($refs === []) { return; }
        $customerId = $refs['projectcheck_customer_id'] ?? null;
        $projectId = $refs['projectcheck_project_id'] ?? null;
        if (!is_int($customerId) || !is_int($projectId) || $customerId < 1 || $projectId < 1
            || ($hasExisting && $customerId !== (int)$arguments['customerId'])) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->requireVisibleCustomer($uid, $customerId);
        $project = $this->access->project($uid, $projectId);
        if ((int)$project->getCustomerId() !== $customerId || (string)$project->getProjectType() !== 'client') {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function references(array $result): array {
        return $this->customers->references(['customer' => $result['customer'] ?? []])
            + $this->projects->references(['project' => $result['project'] ?? []]);
    }
}
