<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Reading;

use OCA\Mcp\Modules\Check\ProjectCheck\Access\ProjectCheckAccess;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckErrors;
use OCA\Mcp\Modules\Check\ProjectCheck\Integration\ProjectCheckNativeServices;
use OCA\Mcp\Modules\Check\ProjectCheck\Presentation\ProjectCheckRecords;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

final class ProjectCheckReader {
    public function __construct(private ProjectCheckAccess $access, private ProjectCheckNativeServices $native) {}

    public function searchProjects(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $query = trim($args['query'] ?? '');
        $limit = $args['limit'] ?? 20;
        $projects = ProjectCheckErrors::run(fn (): array => $this->native->projects()->searchProjects($query, $uid, $limit + 1));
        $items = array_map(ProjectCheckRecords::projectSummary(...), array_slice($projects, 0, $limit));
        return ['items' => $items, 'hasMore' => count($projects) > $limit];
    }

    public function readProject(array $args, string $uid): array {
        $project = $this->access->project($uid, $args['projectId']);
        return ProjectCheckErrors::run(fn (): array => [
            'project' => ProjectCheckRecords::project($project),
            'budget' => ProjectCheckRecords::budget($this->native->budgets()->getProjectBudgetInfo($project, $uid)),
        ]);
    }

    public function listOwnTimeEntries(array $args, string $uid): array {
        if ($uid === '') {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $this->access->assertAppAccess($uid);
        $limit = $args['limit'] ?? 20;
        $offset = $args['offset'] ?? 0;
        return ProjectCheckErrors::run(function () use ($uid, $limit, $offset): array {
            $entries = $this->native->timeEntryMapper()->findAll([
                'user_id' => $uid,
                'limit' => $limit + 1,
                'offset' => $offset,
            ]);
            $page = array_slice($entries, 0, $limit + 1);
            return [
                'items' => array_map(ProjectCheckRecords::ownTimeEntry(...), array_slice($page, 0, $limit)),
                'nextOffset' => count($page) > $limit && $offset + $limit <= 10000 ? $offset + $limit : null,
            ];
        });
    }
}
