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
