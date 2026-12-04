<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Reading;

use DateTimeInterface;
use OCA\Mcp\Modules\Check\NachweisCheck\Access\NachweisCheckAccess;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckErrors;
use OCA\Mcp\Modules\Check\NachweisCheck\Integration\NachweisCheckNativeServices;

final class NachweisCheckReader {
	private const DEFAULT_LIMIT = 20;
	private const MAX_LIMIT = 50;
	private const MAX_OFFSET = 10000;

	public function __construct(
		private NachweisCheckAccess $access,
		private NachweisCheckNativeServices $native,
	) {}

	public function readProject(int $projectId, string $uid): array {
		$this->access->assertProjectRead($uid, $projectId);
		return NachweisCheckErrors::run(function () use ($projectId): array {
			$project = $this->native->projects()->getOrFail($projectId);
			return ['project' => [
				'id' => (int)$project->getId(),
				'name' => (string)$project->getName(),
				'state' => (string)$project->getState(),
				'funderName' => (string)$project->getFunderName(),
				'fundingStart' => self::date($project->getBewStart()),
				'fundingEnd' => self::date($project->getBewEnd()),
			]];
		});
	}

	public function listWorkPackages(array $arguments, string $uid): array {
		$projectId = $arguments['projectId'];
		$limit = self::pageLimit($arguments['limit'] ?? self::DEFAULT_LIMIT);
		$offset = self::pageOffset($arguments['offset'] ?? 0);
		$this->access->assertProjectRead($uid, $projectId);
		return NachweisCheckErrors::run(function () use ($projectId, $limit, $offset): array {
			$rows = $this->native->workPackages()->findByProject($projectId);
			$items = array_map(static fn ($workPackage): array => [
				'id' => (int)$workPackage->getId(),
				'code' => (string)$workPackage->getCode(),
				'title' => (string)$workPackage->getTitle(),
				'state' => (string)$workPackage->getState(),
				'startDate' => self::date($workPackage->getStartDate()),
				'endDate' => self::date($workPackage->getEndDate()),
			], array_slice($rows, $offset, $limit));
			return [
				'projectId' => $projectId,
				'workPackages' => $items,
				'limit' => $limit,
				'offset' => $offset,
				'hasMore' => count($rows) > $offset + $limit,
			];
		});
	}

	public function listDeadlines(array $arguments, string $uid): array {
		$projectId = $arguments['projectId'];
		$limit = self::pageLimit($arguments['limit'] ?? self::DEFAULT_LIMIT);
		$offset = self::pageOffset($arguments['offset'] ?? 0);
		$this->access->assertProjectRead($uid, $projectId);
		return NachweisCheckErrors::run(function () use ($projectId, $limit, $offset): array {
			$rows = $this->native->deadlines()->forProject($projectId);
			$items = array_map(static fn ($deadline): array => [
				'id' => (int)$deadline->getId(),
				'kind' => (string)$deadline->getKind(),
				'dueDate' => self::date($deadline->getDueDate()),
			], array_slice($rows, $offset, $limit));
			return [
				'projectId' => $projectId,
				'deadlines' => $items,
				'limit' => $limit,
				'offset' => $offset,
				'hasMore' => count($rows) > $offset + $limit,
			];
		});
	}

	public function readReadiness(int $projectId, string $uid): array {
		$this->access->assertProjectRead($uid, $projectId);
		return NachweisCheckErrors::run(function () use ($projectId): array {
			$project = $this->native->projects()->getOrFail($projectId);
			$result = $this->native->readiness()->checklist($project);
			return ['projectId' => $projectId, 'ready' => (bool)$result['ready'], 'checks' => array_map(
				static fn (array $check): array => array_intersect_key($check, array_fill_keys(['id', 'severity', 'count'], true)),
				$result['checks'],
			)];
		});
	}

	public function listFinancingPositions(array $arguments, string $uid): array {
		$id = $arguments['projectId'];
		$limit = self::pageLimit($arguments['limit'] ?? self::DEFAULT_LIMIT);
		$offset = self::pageOffset($arguments['offset'] ?? 0);
		$this->access->assertProjectRead($uid, $id);
		return NachweisCheckErrors::run(function () use ($id, $limit, $offset): array {
			$service = $this->native->finplans();
			$plan = $service->activeFor($id);
			$positions = $plan === null ? [] : $service->positions($plan);
			return [
				'projectId' => $id,
				'financingPlanId' => $plan === null ? null : (int)$plan->getId(),
				'positions' => array_map(static fn (object $position): array => [
					'id' => (int)$position->getId(), 'code' => (string)$position->getCode(), 'title' => (string)$position->getTitle(),
				], array_slice($positions, $offset, $limit)),
				'offset' => $offset,
				'limit' => $limit,
				'hasMore' => count($positions) > $offset + $limit,
			];
		});
	}

	private static function pageLimit(mixed $limit): int {
		return max(1, min(self::MAX_LIMIT, is_int($limit) ? $limit : self::DEFAULT_LIMIT));
	}

	private static function pageOffset(mixed $offset): int {
		return max(0, min(self::MAX_OFFSET, is_int($offset) ? $offset : 0));
	}

	private static function date(?DateTimeInterface $date): ?string {
		return $date?->format('Y-m-d');
	}
}
