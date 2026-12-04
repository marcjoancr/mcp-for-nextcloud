<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\SurveyCheck\Presentation\SurveyCheckResult;
use OCA\Mcp\Modules\Check\SurveyCheck\Writing\SurveyCheckDrafts;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateSurveyDraft implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private SurveyCheckDrafts $drafts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'surveycheck',
            'surveycheck_create_survey_draft',
            'create',
            'Create a confidential SurveyCheck draft with results visible to its owner after confirmation.',
            [
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
                'description' => ['type' => 'string', 'maxLength' => 1000],
            ],
            ['title'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return SurveyCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...), $this->drafts->apply(...),
            $this->drafts->authorize(...), $this->drafts->references(...),
        ));
    }
}
