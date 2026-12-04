<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SnackCheck\Integration;

use Closure;

/** Lazily resolves only the qualified SnackCheck 1.2.0 native services. */
final class SnackCheckNativeServices {
	public const APP = 'snackcheck';
	public const VERSION = '1.2.0';

	/** @param Closure(string):object $resolve */
	public function __construct(private Closure $resolve) {}

	public function access(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Service\\AccessControlService');
	}

	public function periods(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Service\\PeriodService');
	}

	public function sites(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Db\\SiteMapper');
	}

	public function catalog(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Service\\CatalogService');
	}

	public function periodRows(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Db\\PeriodMapper');
	}

	public function logs(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Db\\ConsumptionLogMapper');
	}

	public function consumption(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Service\\ConsumptionLogService');
	}

	public function rateLimit(): object {
		return ($this->resolve)('OCA\\SnackCheck\\Service\\RateLimitService');
	}
}
