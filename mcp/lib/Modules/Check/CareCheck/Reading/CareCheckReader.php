<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Reading;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Mcp\Modules\Check\CareCheck\Access\CareCheckAccess;
use OCA\Mcp\Modules\Check\CareCheck\Integration\CareCheckNativeServices;

final class CareCheckReader {
	public function prepareTask(array $args, string $uid): array {
		$actor = $this->access->assertReadAccess($uid);
		try {
			$this->native->acl()->assertStaff($actor);
		} catch (\Throwable) {
			throw new \OCA\Mcp\Mcp\Tools\Results\ToolFailure(\OCA\Mcp\Mcp\Tools\Results\ToolFailure::FORBIDDEN);
		}
		$code = $args['code'];
		$label = trim($args['label']);
		if (preg_match('/^[A-Za-z0-9_.-]{1,48}$/D', $code) !== 1 || $label === '' || mb_strlen($label) > 190) {
			throw new \InvalidArgumentException('Use a valid task code and a non-empty task label.');
		}
		return ['draft' => ['code' => $code, 'label' => $label]];
	}

	public function __construct(
		private CareCheckAccess $access,
		private CareCheckNativeServices $native,
	) {}

	public function readCoverageSummary(string $date, string $uid): array {
		self::assertDate($date);
		$actorRef = $this->access->assertReadAccess($uid);
		$tours = $this->native->tours()->coverage($actorRef, $date);
		$tourCount = count($tours);
		$stopCount = 0;
		$reviewPendingCount = 0;
		foreach ($tours as $tour) {
			foreach ($tour['stops'] as $stop) {
				$stopCount++;
				if (($stop['reviewPending'] ?? false) === true) {
					$reviewPendingCount++;
				}
			}
		}
		unset($tours, $tour, $stop);

		return [
			'date' => $date,
			'tourCount' => $tourCount,
			'stopCount' => $stopCount,
			'reviewPendingCount' => $reviewPendingCount,
		];
	}

	private static function assertDate(string $value): void {
		$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value || (int)$date->format('Y') < 1) {
			throw new InvalidArgumentException('date must be a valid YYYY-MM-DD calendar date.');
		}
	}
}
