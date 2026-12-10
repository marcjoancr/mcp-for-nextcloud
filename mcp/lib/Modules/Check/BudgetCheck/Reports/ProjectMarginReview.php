<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\BudgetCheck\Reports;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Access\BudgetCheckAccess;
use OCA\Mcp\Modules\Check\BudgetCheck\Integration\BudgetCheckNativeServices;
use OCA\Mcp\Modules\Check\BudgetCheck\ProjectWorkspaceLinks\BudgetCheckProjectWorkspaceLinks;
use OCA\Mcp\Modules\Check\BudgetCheck\Reading\BudgetCheckReader;
use OCP\AppFramework\Utility\ITimeFactory;

final class ProjectMarginReview {
    /** @param Closure(string,int):object $projectEditor */
    public function __construct(
        private BudgetCheckAccess $access,
        private BudgetCheckNativeServices $native,
        private BudgetCheckProjectWorkspaceLinks $links,
        private BudgetCheckReader $ledger,
        private ProjectMarginSources $sources,
        private ITimeFactory $time,
        private Closure $projectEditor,
    ) {}

    public function snapshot(array $args, string $uid, bool $lock): array {
        $workspace = $this->access->managerWorkspace($args['workspaceId'], $uid);
        ($this->projectEditor)($uid, $args['projectId']);
        if (!$this->native->supportsProjectMargin()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $link = $this->link($args, $uid);
        if ($lock) {
            $this->native->projectMarginReviews()->lock($args['projectId'], $args['workspaceId']);
            $workspace = $this->access->managerWorkspace($args['workspaceId'], $uid);
            ($this->projectEditor)($uid, $args['projectId']);
            $link = $this->link($args, $uid);
        }
        $budget = $this->ledger->readProjectSummary($args, $uid);
        $today = $this->time->getDateTime('now', new \DateTimeZone($workspace['timezone']))->format('Y-m-d');
        if ($budget['window']['to'] >= $today) {
            throw new \InvalidArgumentException('Review a completed accounting period.');
        }
        $statement = trim($args['statement']);
        if ($statement === '' || preg_match('/[\p{Cc}\p{Cf}]/u', $statement)) {
            throw new \InvalidArgumentException('Describe the evidence used to verify period coverage and actual labor costs.');
        }
        $before = $this->native->projectMarginReviews()->latest($args['workspaceId'], $link['id'], $args['yearMonth'], $uid);
        $source = $this->sources->capture($link, $budget, $uid);
        return [
            'workspaceId' => $args['workspaceId'], 'linkId' => $link['id'], 'projectId' => $args['projectId'],
            'yearMonth' => $args['yearMonth'], 'window' => $source['window'], 'expectedVersion' => $before['version'] ?? 0,
            'fingerprint' => ProjectMarginEvidence::fingerprint($source),
            'assessment' => ProjectMarginEvidence::assess($source, $args['laborAssignments']) + ['taxBasis' => $source['taxBasis']],
            'statement' => $statement,
            'coverageReviewed' => ['projectRevenue', 'allProjectExpenses', 'historicalLaborCosts', 'completePeriod'],
        ];
    }

    public function apply(array $state, string $uid): array {
        $review = $this->native->projectMarginReviews()->record(
            $state['workspaceId'], $state['linkId'], $state['yearMonth'], $state['expectedVersion'],
            $state['fingerprint'], $state['assessment'], $state['statement'], $uid,
        );
        return ['review' => self::publicReview($review)];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        $this->access->managerWorkspace($args['workspaceId'], $uid);
        ($this->projectEditor)($uid, $args['projectId']);
        if (!$this->native->supportsProjectMargin()) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $link = $this->link($args, $uid);
        if ($refs === []) {
            return;
        }
        $review = $this->native->projectMarginReviews()->read(
            $args['workspaceId'], $link['id'], $refs['budgetcheck_margin_review_id'], $uid,
        );
        if ($review['yearMonth'] !== $args['yearMonth'] || $refs['budgetcheck_margin_link_id'] !== $link['id']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
    }

    public function current(array $link, array $budget, string $uid): array {
        if (!$this->native->supportsProjectMargin()) {
            return ['status' => 'native_companion_required'];
        }
        try {
            $review = $this->native->projectMarginReviews()->latest($link['workspaceId'], $link['id'], $budget['yearMonth'], $uid);
            if ($review === null) {
                return ['status' => 'awaiting_review'];
            }
            $source = $this->sources->capture($link, $budget, $uid);
            if (!hash_equals($review['fingerprint'], ProjectMarginEvidence::fingerprint($source))) {
                return ['status' => 'review_outdated', 'reviewId' => $review['id'], 'version' => $review['version']];
            }
            return ['status' => 'confirmed'] + self::publicReview($review);
        } catch (\Throwable $failure) {
            if ($failure instanceof \InvalidArgumentException || $failure instanceof ToolFailure
                || is_a($failure, 'OCA\\BudgetCheck\\Exception\\AccessDeniedException')) {
                return ['status' => 'current_evidence_unavailable'];
            }
            throw $failure;
        }
    }

    public static function references(array $result): array {
        return [
            'budgetcheck_margin_review_id' => $result['review']['id'],
            'budgetcheck_margin_link_id' => $result['review']['linkId'],
        ];
    }

    private function link(array $args, string $uid): array {
        $link = $this->links->readByProject(['projectId' => $args['projectId']], $uid)['link'] ?? null;
        if ($link === null || $link['workspaceId'] !== $args['workspaceId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        return $link;
    }

    private static function publicReview(array $review): array {
        unset($review['fingerprint']);
        return $review;
    }
}
