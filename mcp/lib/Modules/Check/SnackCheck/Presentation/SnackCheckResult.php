<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Presentation;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;

final class SnackCheckResult {
	public static function structured(array $data): array {
		return ToolResult::json($data) + ['structuredContent' => $data];
	}

	public static function line(array $row): array {
		$createdAt = $row['created_at'] ?? null;
		if (is_string($createdAt) && $createdAt !== '') {
			$createdAt = new \DateTimeImmutable($createdAt);
		}
		return [
			'item' => (string)($row['item_name_snap'] ?? ''),
			'quantity' => (int)($row['qty'] ?? 0),
			'lineTotalCents' => (int)($row['line_total_cents'] ?? 0),
			'createdAt' => $createdAt instanceof \DateTimeInterface
				? $createdAt->format(\DateTimeInterface::ATOM)
				: null,
		];
	}

	public static function catalogItem(array $row): array {
		return [
			'id' => (int)$row['id'],
			'name' => (string)$row['name'],
			'unitPriceCents' => (int)$row['price_cents'],
			'currency' => (string)$row['currency'],
		];
	}
}
