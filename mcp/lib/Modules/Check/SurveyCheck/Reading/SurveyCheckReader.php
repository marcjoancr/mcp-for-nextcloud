<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Reading;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\SurveyCheck\Access\SurveyCheckAccess;
use OCA\Mcp\Modules\Check\SurveyCheck\Integration\SurveyCheckNativeServices;
use OCA\Mcp\Modules\Check\SurveyCheck\Privacy\SurveyCheckAggregatePolicy;

/** Reads native results and delegates output filtering to a privacy policy. */
final class SurveyCheckReader {
	public function __construct(
		private SurveyCheckAccess $access,
		private SurveyCheckNativeServices $native,
		private SurveyCheckAggregatePolicy $privacy,
	) {}

	public function readAggregatedResults(array $arguments, string $uid): array {
		$this->access->assertAppAccess($uid);
		$surveyId = $arguments['surveyId'] ?? null;
		if (!is_int($surveyId) || $surveyId < 1) {
			throw new \InvalidArgumentException('surveyId must be a positive integer.');
		}

		$survey = $this->access->ownerSurvey($uid, $surveyId);
		if ($survey->getStatus() !== 'archived') {
			throw new ToolFailure(ToolFailure::FORBIDDEN);
		}

		$questions = $this->native->questions()->listForSurvey($surveyId);
		$this->privacy->assertQuestionLimit(count($questions));
		$demographicIds = [];
		foreach ($questions as $question) {
			if ($question->getDemographic() === 1) {
				$demographicIds[(int)$question->getId()] = true;
			}
		}

		$nativeResults = $this->native->results()->resultsFor($survey);
		return ['surveyId' => $surveyId] + $this->privacy->project($nativeResults, $demographicIds, count($questions));
	}
}
