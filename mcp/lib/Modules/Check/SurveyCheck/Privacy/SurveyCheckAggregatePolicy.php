<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Privacy;

/** Enforces the question and answer suppression rules for public aggregates. */
final class SurveyCheckAggregatePolicy {
	private const FLOOR = 5;
	private const MAX_QUESTIONS = 100;
	private const SAFE_TYPES = ['single', 'multi', 'rating', 'nps', 'likert', 'consent'];

	/**
	 * @param array<string,mixed> $nativeResults
	 * @param array<int,true> $demographicIds
	 * @return array{underFloor:bool,questions:list<array{question:string,type:string,suppressed:bool,aggregate:?array}>}
	 */
	public function project(array $nativeResults, array $demographicIds, int $questionCount): array {
		$this->assertQuestionLimit($questionCount);

		$underFloor = ($nativeResults['under_floor'] ?? true) !== false;
		$projected = [];
		foreach (($nativeResults['questions'] ?? []) as $row) {
			if (!is_array($row) || !is_string($row['type'] ?? null) || !in_array($row['type'], self::SAFE_TYPES, true)) {
				continue;
			}
			$id = $row['id'] ?? null;
			if (!is_int($id) || isset($demographicIds[$id])) {
				continue;
			}
			$title = $row['title'] ?? null;
			if (!is_string($title) || $title === '') {
				continue;
			}
			[$aggregate, $suppressed] = $this->aggregate($row, $underFloor);
			$projected[] = [
				'question' => $title,
				'type' => $row['type'],
				'suppressed' => $suppressed,
				'aggregate' => $suppressed ? null : $aggregate,
			];
		}

		return ['underFloor' => $underFloor, 'questions' => $projected];
	}

	public function assertQuestionLimit(int $questionCount): void {
		if ($questionCount > self::MAX_QUESTIONS) {
			throw new \InvalidArgumentException('This survey exceeds the supported results question limit.');
		}
	}

	/** @return array{?array,bool} */
	private function aggregate(array $row, bool $underFloor): array {
		$aggregate = $row['aggregate'] ?? null;
		if ($underFloor || ($row['suppressed'] ?? true) !== false || !is_array($aggregate)) {
			return [null, true];
		}

		if ($row['type'] === 'consent') {
			$result = $this->consent($aggregate);
			return $result === null ? [null, true] : [$result, false];
		}

		$n = $aggregate['n'] ?? null;
		if (!is_int($n) || $n < self::FLOOR) {
			return [null, true];
		}

		$result = match ($row['type']) {
			'single', 'multi' => $this->choice($aggregate, $n, $row['type']),
			'rating' => $this->rating($aggregate, $n),
			'nps' => $this->nps($aggregate, $n),
			'likert' => $this->likert($aggregate, $n),
			default => null,
		};
		return $result === null ? [null, true] : [$result, false];
	}

	private function choice(array $aggregate, int $n, string $type): ?array {
		$counts = $aggregate['counts'] ?? null;
		$pct = $aggregate['pct'] ?? null;
		if (!is_array($counts) || $counts === [] || !is_array($pct)) {
			return null;
		}
		$cleanCounts = [];
		$cleanPct = [];
		foreach ($counts as $key => $count) {
			if ((!is_string($key) && !is_int($key)) || !is_int($count) || $count < 0 || $this->rare($count)) {
				return null;
			}
			$percent = $pct[$key] ?? null;
			if (!is_int($percent) && !is_float($percent)) {
				return null;
			}
			$cleanCounts[$key] = $count;
			$cleanPct[$key] = (float)$percent;
		}
		if ($type === 'single') {
			$unlisted = $n - array_sum($cleanCounts);
			if ($unlisted < 0 || $this->rare($unlisted)) {
				return null;
			}
		}
		return ['n' => $n, 'counts' => $cleanCounts, 'pct' => $cleanPct];
	}

	private function rating(array $aggregate, int $n): ?array {
		if (!$this->safeHistogram($aggregate['histogram'] ?? null, $n)) {
			return null;
		}
		$mean = $aggregate['mean'] ?? null;
		$median = $aggregate['median'] ?? null;
		if ((!is_int($mean) && !is_float($mean)) || (!is_int($median) && !is_float($median))) {
			return null;
		}
		return ['n' => $n, 'mean' => (float)$mean, 'median' => (float)$median];
	}

	private function nps(array $aggregate, int $n): ?array {
		if (!$this->safeHistogram($aggregate['histogram'] ?? null, $n) || !is_int($aggregate['nps'] ?? null)) {
			return null;
		}
		return ['n' => $n, 'nps' => $aggregate['nps']];
	}

	private function likert(array $aggregate, int $n): ?array {
		$matrix = $aggregate['matrix'] ?? null;
		if (!is_array($matrix) || $matrix === []) {
			return null;
		}
		$clean = [];
		foreach ($matrix as $rowId => $cell) {
			if (!is_string($rowId) || !is_array($cell) || !$this->safeCounts($cell['counts'] ?? null)) {
				return null;
			}
			$answered = array_sum($cell['counts']);
			if ($answered > $n || $this->rare($n - $answered)) {
				return null;
			}
			$mean = $cell['mean'] ?? null;
			if ($mean !== null && !is_int($mean) && !is_float($mean)) {
				return null;
			}
			$clean[$rowId] = ['counts' => $cell['counts'], 'mean' => $mean === null ? null : (float)$mean];
		}
		return ['n' => $n, 'matrix' => $clean];
	}

	private function consent(array $aggregate): ?array {
		$count = $aggregate['count'] ?? null;
		$granted = $aggregate['granted'] ?? null;
		if (!is_int($count) || $count < self::FLOOR || !is_int($granted) || $granted < 0 || $granted > $count) {
			return null;
		}
		$declined = $count - $granted;
		if ($this->rare($granted) || $this->rare($declined)) {
			return null;
		}
		return ['count' => $count, 'granted' => $granted];
	}

	private function safeHistogram(mixed $histogram, int $n): bool {
		return $this->safeCounts($histogram) && array_sum($histogram) === $n;
	}

	private function safeCounts(mixed $counts): bool {
		if (!is_array($counts) || $counts === []) {
			return false;
		}
		foreach ($counts as $key => $count) {
			if ((!is_int($key) && !is_string($key)) || !is_int($count) || $count < 0 || $this->rare($count)) {
				return false;
			}
		}
		return true;
	}

	private function rare(int $count): bool {
		return $count > 0 && $count < self::FLOOR;
	}
}
