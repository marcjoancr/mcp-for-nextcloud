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
use OCP\IURLGenerator;

final class ProjectCheckReader {
    public function __construct(
        private ProjectCheckAccess $access,
        private ProjectCheckNativeServices $native,
        private IURLGenerator $urls,
    ) {}

    public function searchProjects(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $query = trim($args['query'] ?? '');
        $limit = $args['limit'] ?? 20;
        if (!isset($args['customerId'])) {
            if (isset($args['offset'])) {
                throw new \InvalidArgumentException('Choose an exact customer ID to page the project search.');
            }
            $projects = ProjectCheckErrors::run(fn (): array => $this->native->projects()->searchProjects($query, $uid, $limit + 1));
            return [
                'items' => array_map(ProjectCheckRecords::projectSummary(...), array_slice($projects, 0, $limit)),
                'hasMore' => count($projects) > $limit,
            ];
        }
        $this->access->requireVisibleCustomer($uid, $args['customerId']);
        $offset = $args['offset'] ?? 0;
        $projects = ProjectCheckErrors::run(fn (): array => $this->native->projects()->getUserScopedProjects($uid, [
            'customer_id' => $args['customerId'], 'search' => $query, 'limit' => $limit + 1,
            'offset' => $offset, 'sort' => 'id', 'direction' => 'ASC',
        ]));
        $hasMore = count($projects) > $limit;
        return [
            'items' => array_map(ProjectCheckRecords::projectSummary(...), array_slice($projects, 0, $limit)),
            'hasMore' => $hasMore,
            'nextOffset' => $hasMore && $offset + $limit <= 10000 ? $offset + $limit : null,
        ];
    }

    public function listWithoutCommercialPrice(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $afterId = $args['afterId'] ?? 0;
        $limit = $args['limit'] ?? 50;
        $projects = ProjectCheckErrors::run(fn (): array => $this->native->projects()->listProjectsWithoutCommercialPrice($uid, $afterId, $limit + 1));
        $items = [];
        foreach (array_slice($projects, 0, $limit) as $project) {
            $detail = ProjectCheckRecords::project($project);
            $items[] = ProjectCheckRecords::projectSummary($project) + [
                'source' => ['app' => 'projectcheck', 'id' => $detail['id'],
                    'url' => $this->urls->linkToRouteAbsolute('projectcheck.project.show', ['id' => $detail['id']])],
                'reason' => 'commercial_price_unknown', 'commercialPrice' => ProjectCheckRecords::commercialPrice($project),
                'customer' => $detail['customer'], 'projectEndDate' => $detail['endDate'],
            ];
        }
        $hasMore = count($projects) > $limit;
        return ['items' => $items, 'afterId' => $afterId, 'limit' => $limit, 'hasMore' => $hasMore,
            'nextAfterId' => $hasMore ? $items[array_key_last($items)]['id'] : null, 'asOfUtc' => gmdate(DATE_ATOM),
            'coverage' => $hasMore ? 'page_incomplete' : 'visible_after_cursor'];
    }

    public function readProject(array $args, string $uid): array {
        $project = $this->access->project($uid, $args['projectId']);
        return ProjectCheckErrors::run(fn (): array => [
            'project' => ProjectCheckRecords::project($project) + [
                'url' => $this->urls->linkToRouteAbsolute('projectcheck.project.show', ['id' => (int)$project->getId()]),
            ] + ($this->native->supportsProjectDetails()
                ? ['commercialPrice' => ProjectCheckRecords::commercialPrice($project)] : []),
            'statusTransition' => $this->access->statusTransition($uid, $project),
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

    public function searchCustomers(array $args, string $uid): array {
        $this->access->assertAppAccess($uid);
        $query = trim((string)$args['query']);
        if ($query === '') {
            throw new \InvalidArgumentException('Customer search query must not be empty.');
        }
        $limit = max(1, min(100, (int)($args['limit'] ?? 20)));
        $offset = max(0, min(10000, (int)($args['offset'] ?? 0)));
        $customers = ProjectCheckErrors::run(function () use ($uid, $query, $limit, $offset): array {
            $filters = $this->native->customers()->getCustomerListFiltersForUser($uid, [
                'search' => $query,
                'limit' => $limit + 1,
                'offset' => $offset,
            ]);
            return $this->native->customers()->getCustomers($filters);
        });
        $page = array_slice($customers, 0, $limit + 1);
        $hasMore = count($page) > $limit;
        return [
            'items' => array_map(static fn (object $customer): array => [
                'id' => (int)$customer->getId(),
                'name' => (string)$customer->getName(),
            ], array_slice($page, 0, $limit)),
            'hasMore' => $hasMore,
            'nextOffset' => $hasMore && $offset + $limit <= 10000 ? $offset + $limit : null,
        ];
    }

    public function listProjectTimeEntries(array $args, string $uid): array {
        [$project, $filters] = $this->teamTimeScope($args, $uid);
        $limit = max(1, min(100, (int)($args['limit'] ?? 50)));
        $offset = max(0, min(10000, (int)($args['offset'] ?? 0)));
        $entries = $this->teamTimeRows($filters + ['limit' => $limit + 1, 'offset' => $offset]);
        $page = array_slice($entries, 0, $limit + 1);
        return [
            'project' => ProjectCheckRecords::projectSummary($project),
            'items' => array_map(ProjectCheckRecords::teamTimeEntry(...), array_slice($page, 0, $limit)),
            'nextOffset' => count($page) > $limit && $offset + $limit <= 10000 ? $offset + $limit : null,
        ];
    }

    /** Read one complete, bounded source snapshot without offset pagination. */
    public function readTeamTimeEvidence(array $args, string $uid, int $limit): array {
        [, $filters] = $this->teamTimeScope($args, $uid);
        $entries = $this->teamTimeRows($filters + ['limit' => $limit + 1]);
        if (count($entries) > $limit) {
            throw new \InvalidArgumentException('This period exceeds the supported review size for team time entries.');
        }
        return array_map(ProjectCheckRecords::teamTimeEntry(...), $entries);
    }

    private function teamTimeScope(array $args, string $uid): array {
        $projectId = (int)$args['projectId'];
        $project = $this->access->project($uid, $projectId);
        $canSeeTeam = $this->native->projects()->canUserViewAllTimeEntries($uid)
            || $this->native->projects()->canUserSettleProject($uid, $projectId);
        if (!$canSeeTeam) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
        $from = self::date((string)$args['from']);
        $to = self::date((string)$args['to']);
        if ($to < $from || $to > $from->add(new \DateInterval('P1Y'))) {
            throw new \InvalidArgumentException('Use an ordered time-entry period of up to one year.');
        }
        return [$project, ['project_id' => $projectId, 'date_from' => $from->format('Y-m-d'), 'date_to' => $to->format('Y-m-d')]];
    }

    private function teamTimeRows(array $filters): array {
        return ProjectCheckErrors::run(fn (): array => $this->native->timeEntryMapper()->findAll($filters));
    }

    private static function date(string $value): \DateTimeImmutable {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \InvalidArgumentException('Use a valid YYYY-MM-DD date.');
        }
        return $date;
    }
}
