<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Reading;

use OCA\Mcp\Modules\Check\SnackCheck\Access\SnackCheckAccess;
use OCA\Mcp\Modules\Check\SnackCheck\Integration\SnackCheckNativeServices;
use OCA\Mcp\Modules\Check\SnackCheck\Presentation\SnackCheckResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

final class SnackCheckReader {
	public const MAX_CATALOG_OFFSET = 10_000;

	private const MAX_LIMIT = 50;

	public function __construct(
		private SnackCheckAccess $access,
		private SnackCheckNativeServices $native,
		private IDBConnection $db,
	) {}

	public function listMyConsumptions(array $arguments, string $uid): array {
		$this->access->assertAppAccess($uid);
		$limit = $this->limit($arguments['limit'] ?? 20);
		$period = $this->native->periods()->findOpen();
		if ($period === null) {
			$period = $this->native->periods()->findLatestClosed();
		}
		if ($period === null) {
			return ['period' => null, 'items' => [], 'truncated' => false];
		}

		$query = $this->db->getQueryBuilder();
		$rows = $query->select('item_name_snap', 'qty', 'line_total_cents', 'created_at')
			->from('snk_consumption_logs')
			->where($query->expr()->eq('period_id', $query->createNamedParameter((int)$period->getId(), IQueryBuilder::PARAM_INT)))
			->andWhere($query->expr()->eq('user_id', $query->createNamedParameter($uid)))
			->andWhere($query->expr()->eq('logged_by', $query->createNamedParameter($uid)))
			->andWhere($query->expr()->isNull('voided_at'))
			->andWhere($query->expr()->neq('billing_bucket', $query->createNamedParameter('company_hospitality')))
			->orderBy('created_at', 'DESC')
			->addOrderBy('id', 'DESC')
			->setMaxResults($limit + 1)
			->executeQuery();
		try {
			$items = array_map(SnackCheckResult::line(...), $rows->fetchAll());
		} finally {
			$rows->closeCursor();
		}

		return [
			'period' => ['label' => (string)$period->getLabel(), 'state' => (string)$period->getState()],
			'items' => array_slice($items, 0, $limit),
			'truncated' => count($items) > $limit,
		];
	}

	public function listDefaultSiteItems(array $arguments, string $uid): array {
		$site = $this->access->defaultSite($uid);
		$siteId = (int)$site->getId();
		$offset = $arguments['offset'] ?? 0;
		if (!is_int($offset) || $offset < 0 || $offset > self::MAX_CATALOG_OFFSET) {
			throw new \InvalidArgumentException('Catalog offset is outside the supported range.');
		}
		$limit = $this->limit($arguments['limit'] ?? 20);
		$query = $this->db->getQueryBuilder();
		$result = $query->select('id', 'name', 'price_cents', 'currency')
			->from('snk_catalog_items')
			->where($query->expr()->eq('site_id', $query->createNamedParameter($siteId, IQueryBuilder::PARAM_INT)))
			->andWhere($query->expr()->eq('active', $query->createNamedParameter(1, IQueryBuilder::PARAM_INT)))
			->orderBy('sort_order', 'ASC')
			->addOrderBy('name', 'ASC')
			->addOrderBy('id', 'ASC')
			->setFirstResult($offset)
			->setMaxResults($limit + 1)
			->executeQuery();
		try {
			$rows = $result->fetchAll();
		} finally {
			$result->closeCursor();
		}

		return [
			'site' => ['id' => $siteId, 'name' => (string)$site->getName()],
			'items' => array_map(SnackCheckResult::catalogItem(...), array_slice($rows, 0, $limit)),
			'nextOffset' => count($rows) > $limit && $offset + $limit <= self::MAX_CATALOG_OFFSET ? $offset + $limit : null,
		];
	}

	private function limit(mixed $value): int {
		if (!is_int($value) || $value < 1) {
			throw new \InvalidArgumentException('limit must be a positive integer.');
		}
		return min(self::MAX_LIMIT, $value);
	}
}
