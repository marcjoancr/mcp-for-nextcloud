<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\SurveyCheck\Access\SurveyCheckAccess;
use OCA\Mcp\Modules\Check\SurveyCheck\Integration\SurveyCheckNativeServices;

final class SurveyCheckDrafts {
    public function __construct(
        private SurveyCheckAccess $access,
        private SurveyCheckNativeServices $native,
    ) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->authorize($arguments, $uid, []);
        $sanitizer = $this->native->sanitizer();
        $title = $sanitizer->title($arguments['title']);
        if ($title === '') {
            throw new \InvalidArgumentException('Use a title for the survey draft.');
        }
        $description = isset($arguments['description']) ? $sanitizer->plainText($arguments['description'], 5000) : null;

        return ['after' => ['title' => $title, 'description' => $description]];
    }

    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        $survey = $this->native->surveys()->create($uid, $after['title'], $after['description']);
        $id = (int)$survey->getId();
        if ($id < 1 || $survey->getOwnerUid() !== $uid || $survey->getStatus() !== 'draft'
            || $survey->getResultsVisibility() !== 'owner' || $survey->getTier() !== 'confidential'
            || $survey->getTitle() !== $after['title'] || $survey->getDescription() !== $after['description']) {
            throw new \LogicException('SurveyCheck did not create the expected private draft.');
        }
        return ['survey' => ['id' => $id, 'title' => $after['title'], 'status' => 'draft']];
    }

    public function authorize(array $arguments, string $uid, array $privateRefs): void {
        $this->access->assertAuthorAccess($uid);
        if (isset($privateRefs['surveycheck_survey_id'])) {
            $survey = $this->access->ownerSurvey($uid, $privateRefs['surveycheck_survey_id']);
            if ($survey->getOwnerUid() !== $uid) {
                throw new ToolFailure(ToolFailure::NOT_FOUND);
            }
        }
    }

    public function references(array $result): array {
        return ['surveycheck_survey_id' => $result['survey']['id']];
    }
}
