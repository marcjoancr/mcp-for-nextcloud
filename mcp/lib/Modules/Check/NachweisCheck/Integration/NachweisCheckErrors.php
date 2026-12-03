<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Integration;

use Closure;
use OCA\Mcp\Mcp\Tools\Results\ToolFailure;

final class NachweisCheckErrors {
	public static function run(Closure $operation): mixed {
		try {
			return $operation();
		} catch (ToolFailure|\InvalidArgumentException $failure) {
			throw $failure;
		} catch (\Throwable $failure) {
			if (is_a($failure, 'OCA\\NachweisCheck\\Exception\\NotFoundException')
				|| $failure instanceof \OCP\AppFramework\Db\DoesNotExistException) {
				throw new ToolFailure(ToolFailure::NOT_FOUND);
			}
			if (is_a($failure, 'OCA\\NachweisCheck\\Exception\\ForbiddenException')) {
				throw new ToolFailure(ToolFailure::FORBIDDEN);
			}
			throw new ToolFailure('NachweisCheck could not complete the request.');
		}
	}
}
