<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ContractCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\ContractCheck\Access\ContractCheckAccess;
use OCA\Mcp\Modules\Check\ContractCheck\Integration\ContractCheckNativeServices;
use OCA\Mcp\Modules\Check\ContractCheck\Presentation\ContractCheckResult;

/** Confirmation-backed adapter to ContractService::transition(). */
final class ContractCheckTransitions
{
	private const TARGETS = [
		'activate' => ['from' => ['draft'], 'to' => 'active'],
		'terminate' => ['from' => ['active'], 'to' => 'terminated'],
		'archive' => ['from' => ['draft', 'terminated', 'expired'], 'to' => 'archived'],
		'reopen' => ['from' => ['archived'], 'to' => 'active'],
	];

	public function __construct(
		private ContractCheckAccess $access,
		private ContractCheckNativeServices $native,
	) {
	}

	public function snapshot(string $action, array $arguments, string $uid, bool $lock): array
	{
		$this->access->requireManager($uid);
		$contract = $this->editableContract((int)$arguments['id'], $uid);
		$before = $contract->toArray();
		if (($before['revision'] ?? null) !== $arguments['revision']) {
			throw new ToolFailure(ToolFailure::CONFLICT);
		}
		$rule = self::TARGETS[$action] ?? null;
		if ($rule === null) {
			throw new \LogicException('Unknown ContractCheck lifecycle action.');
		}
		if (!in_array($before['status'] ?? null, $rule['from'], true)) {
			throw new ToolFailure('ContractCheck does not allow this transition from the current status.');
		}
		$terminatedAt = $before['terminatedAt'] ?? null;
		if ($action === 'terminate') {
			$terminatedAt = $arguments['terminatedAt'] ?? null;
			if (!is_string($terminatedAt) || !\OCA\ContractCheck\Domain\DateMath::isValid($terminatedAt)) {
				throw new ToolFailure('Termination requires a valid date in YYYY-MM-DD format.');
			}
		}

		$serialized = $this->native->deadlines()->serialize($contract, $uid, false);
		$schedule = array_intersect_key($serialized, array_flip([
			'startDate', 'endDate', 'termKind', 'renewalValue', 'renewalUnit',
			'noticeValue', 'noticeUnit', 'noticeAnchor', 'deadline', 'deadlineInstanceId',
		]));
		$revision = (int)$contract->toArray()['revision'];
		return [
			'target' => [
				'id' => (int)$contract->getId(),
				'title' => (string)$contract->getTitle(),
				'revision' => $revision,
				'status' => (string)$contract->getStatus(),
			],
			'before' => [
				'status' => (string)$contract->getStatus(),
				'terminatedAt' => $contract->getTerminatedAtString(),
				'revision' => $revision,
				'schedule' => $schedule,
			],
			'after' => [
				'status' => $rule['to'],
				'terminatedAt' => $terminatedAt,
				'revision' => $revision + 1,
				'schedule' => $schedule,
			],
		];
	}

	public function apply(array $state, string $uid): array
	{
		$this->access->requireManager($uid);
		$action = match ($state['action'] ?? null) {
			'contractcheck_activate_contract' => 'activate',
			'contractcheck_terminate_contract' => 'terminate',
			'contractcheck_archive_contract' => 'archive',
			'contractcheck_reopen_contract' => 'reopen',
			default => null,
		};
		if ($action === null || !isset(self::TARGETS[$action])) {
			throw new \LogicException('Invalid planned ContractCheck lifecycle action.');
		}
		$params = $action === 'terminate' ? ['terminatedAt' => $state['after']['terminatedAt']] : [];
		try {
			$contract = $this->native->contracts()->transition(
				$state['target']['id'],
				$action,
				$params,
				$state['target']['revision'],
				$uid,
			);
		} catch (\Throwable $failure) {
			if (is_a($failure, 'OCA\\ContractCheck\\Exception\\ValidationException')) {
				throw new ToolFailure('Complete the contract term and notice fields before activating it.');
			}
			if (is_a($failure, 'OCA\\ContractCheck\\Exception\\StateException')) {
				throw new ToolFailure('ContractCheck does not allow this transition from the current status.');
			}
			throw $failure;
		}
		$row = $this->native->deadlines()->serialize($contract, $uid, false);
		$result = ContractCheckResult::contract($row);
		$result['terminatedAt'] = $contract->getTerminatedAtString();
		return ['contract' => $result];
	}

	/** Authorization deliberately does not enforce the pre-transition status.
	 * This lets an actor replay their already-confirmed archive operation after
	 * the contract became archived, while still rechecking current permissions.
	 */
	public function authorize(string $action, array $arguments, string $uid, array $privateRefs): void
	{
		$this->access->requireManager($uid);
		$id = $privateRefs['contractcheck_contract_id'] ?? $arguments['id'];
		$this->editableContract((int)$id, $uid);
	}

	public function references(array $result): array
	{
		$id = $result['contract']['id'] ?? null;
		if (!is_int($id) || $id < 1) {
			throw new \LogicException('ContractCheck returned an invalid contract identity.');
		}
		return ['contractcheck_contract_id' => $id];
	}

	private function editableContract(int $id, string $uid): object
	{
		try {
			$contract = $this->native->contracts()->getForUser($id, $uid);
		} catch (\Throwable $failure) {
			if (is_a($failure, 'OCA\\ContractCheck\\Exception\\NotFoundException')) {
				throw new ToolFailure(ToolFailure::NOT_FOUND);
			}
			throw $failure;
		}
		if (!$this->native->access()->canEditContract($contract, $uid)) {
			throw new ToolFailure(ToolFailure::NOT_FOUND);
		}
		return $contract;
	}
}
