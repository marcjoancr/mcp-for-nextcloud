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
use OCA\Mcp\Modules\Check\ProjectCheck\Presentation\ProjectCheckRecords;
use OCP\IDBConnection;

final class ProjectCheckCommercialPrice {
    public function __construct(
        private ProjectCheckAccess $access,
        private ProjectCheckNativeServices $native,
        private IDBConnection $db,
    ) {}

    public function snapshot(array $args, string $uid, bool $lock): array {
        $id = $args['projectId'];
        $project = $this->access->requireCommercialPriceEditor($uid, $id);
        if ($lock) {
            $qb = $this->db->getQueryBuilder();
            $qb->update('pc_projects')->set('updated_at', $qb->createFunction('updated_at'))
                ->where($qb->expr()->eq('id', $qb->createNamedParameter($id, \PDO::PARAM_INT)))
                ->executeStatement();
            $project = $this->access->requireCommercialPriceEditor($uid, $id);
        }
        $status = $args['status'];
        $type = $args['priceType'] ?? null;
        $amount = $args['amount'] ?? null;
        $currency = $args['currency'] ?? null;
        if ($status === 'unknown' || $status === 'free') {
            if ($type !== null || $amount !== null || $currency !== null) {
                throw new \InvalidArgumentException('Clear the type, amount and currency for an unknown or explicitly free price.');
            }
        } elseif ($type === null || $amount === null || $currency === null || preg_match('/^0(?:\.0{1,2})?$/D', $amount) === 1) {
            throw new \InvalidArgumentException('Specify the type, positive amount and currency for an estimated or agreed price.');
        }
        return [
            'target' => ['id' => $id, 'name' => (string)$project->getName(), 'revision' => $project->getUpdatedAt()?->format(DATE_ATOM)],
            'before' => ProjectCheckRecords::commercialPrice($project),
            'after' => ['status' => $status, 'type' => $type, 'amount' => $amount, 'currency' => $currency],
        ];
    }

    public function apply(array $state, string $uid): array {
        $after = $state['after'];
        $project = ProjectCheckErrors::run(fn () => $this->native->projects()->updateProject($state['target']['id'], [
            'price_intent_status' => $after['status'],
            'price_intent_type' => $after['type'],
            'price_intent_amount' => $after['amount'],
            'price_intent_currency' => $after['currency'],
        ]));
        return ['project' => ProjectCheckRecords::project($project) + ['commercialPrice' => ProjectCheckRecords::commercialPrice($project)]];
    }

    public function authorize(array $args, string $uid, array $refs): void {
        if (($refs['projectcheck_project_id'] ?? $args['projectId']) !== $args['projectId']) {
            throw new ToolFailure(ToolFailure::NOT_FOUND);
        }
        $this->access->requireCommercialPriceEditor($uid, $args['projectId']);
    }

    public function references(array $result): array {
        return ['projectcheck_project_id' => $result['project']['id']];
    }
}
