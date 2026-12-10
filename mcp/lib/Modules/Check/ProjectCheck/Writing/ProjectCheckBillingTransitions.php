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
use OCA\ProjectCheck\Util\BillingStatus;

/**
 * MCP binding for one native billing marker transition. The caller-owned
 * CheckLocalWrite transaction contains the native row/counter writes and the
 * MCP completion receipt.
 */
final class ProjectCheckBillingTransitions {
	public function __construct(
		private ProjectCheckAccess $access,
		private ProjectCheckNativeServices $native,
		private \Closure $lockEntry,
	) {}

	public function snapshot(array $arguments, string $uid, bool $lock): array {
		if (!$this->native->supportsBillingTransitions()) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
		$id = (int)($arguments['timeEntryId'] ?? 0);
		$expected = (string)($arguments['expectedBillingStatus'] ?? '');
		$target = (string)($arguments['targetBillingStatus'] ?? '');
		if ($id < 1 || !BillingStatus::isValid($expected) || !BillingStatus::isValid($target)) {
			throw new \InvalidArgumentException('Choose a valid entry and billing status transition.');
		}
		$this->access->assertAppAccess($uid);
		$entry = ProjectCheckErrors::run(fn () => $this->native->timeEntryMapper()->find($id));
		if ($entry === null || !$this->native->projects()->canUserSettleProject($uid, (int)$entry->getProjectId())) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		if ($lock) {
			($this->lockEntry)($id, (string)$entry->getUserId());
			$entry = ProjectCheckErrors::run(fn () => $this->native->timeEntryMapper()->find($id));
			if ($entry === null || !$this->native->projects()->canUserSettleProject($uid, (int)$entry->getProjectId())) {
				throw new ToolFailure(ToolFailure::NOT_FOUND);
			}
		}
		if ((string)$entry->getBillingStatus() !== $expected) {
			throw new \InvalidArgumentException('The entry billing status changed. Read it again before confirming.');
		}
		if (!BillingStatus::isTransitionAllowed($expected, $target)) {
			throw new \InvalidArgumentException('This billing status transition is not allowed by ProjectCheck.');
		}
		return [
			'target' => ['timeEntryId' => $id, 'projectId' => (int)$entry->getProjectId()],
			'before' => [
				'billingStatus' => $expected,
				'updatedAt' => $entry->getUpdatedAt()?->format(DATE_ATOM),
				'userId' => (string)$entry->getUserId(),
				'date' => (string)$entry->getFormattedDate(),
				'hours' => (float)$entry->getHours(),
				'hourlyRate' => $entry->getHourlyRate(),
			],
			'after' => ['billingStatus' => $target],
		];
	}

	public function apply(array $state, string $uid): array {
		if (!$this->native->supportsBillingTransitions()) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
		$result = ProjectCheckErrors::run(fn () => $this->native->billingTransitions()->changeStatusWithinTransaction(
			(int)$state['target']['timeEntryId'],
			(string)$state['before']['billingStatus'],
			(string)$state['after']['billingStatus'],
			$uid,
		));
		$entry = $result['entry'];
		return [
			'timeEntry' => [
				'id' => (int)$entry->getId(),
				'projectId' => (int)$entry->getProjectId(),
				'billingStatus' => (string)$entry->getBillingStatus(),
				'fromStatus' => (string)$result['fromStatus'],
				'toStatus' => (string)$result['toStatus'],
			],
		];
	}

	public function authorize(array $arguments, string $uid, array $privateRefs): void {
		if (!$this->native->supportsBillingTransitions()) {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}
		$this->access->assertAppAccess($uid);
		$id = (int)($privateRefs['projectcheck_time_entry_id'] ?? $arguments['timeEntryId'] ?? 0);
		if ($id < 1) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		$entry = ProjectCheckErrors::run(fn () => $this->native->timeEntryMapper()->find($id));
		if ($entry === null
			|| (int)$entry->getId() !== (int)$arguments['timeEntryId']
			|| (isset($privateRefs['projectcheck_project_id']) && (int)$entry->getProjectId() !== (int)$privateRefs['projectcheck_project_id'])
			|| !$this->native->projects()->canUserSettleProject($uid, (int)$entry->getProjectId())) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
	}

	public function references(array $result): array {
		$id = $result['timeEntry']['id'] ?? null;
		$projectId = $result['timeEntry']['projectId'] ?? null;
		if (!is_int($id) || $id < 1 || !is_int($projectId) || $projectId < 1) {
			throw new \LogicException('ProjectCheck did not return valid billing-transition references.');
		}
		return ['projectcheck_time_entry_id' => $id, 'projectcheck_project_id' => $projectId];
	}

	/** Emit native best-effort effects after the outer transaction commits, once per non-replayed operation. */
	public function publishCommitted(array $result, string $uid): void {
		$transition = $result['timeEntry'] ?? null;
		$operation = $result['operation'] ?? null;
		if (!is_array($transition) || !is_array($operation)
			|| ($operation['state'] ?? null) !== 'succeeded' || ($operation['replayed'] ?? true) !== false) {
			return;
		}
		try {
			$this->native->billingTransitions()->publishCommittedStatusChange(
				$uid,
				(int)$transition['id'],
				(string)$transition['fromStatus'],
				(string)$transition['toStatus'],
			);
		} catch (\Throwable) {
			// These native activity and notification effects are explicitly best-effort.
		}
	}
}
