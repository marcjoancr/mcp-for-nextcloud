<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\NachweisCheck\Integration;

use Closure;

/** Lazily resolves only the native NachweisCheck 0.4.3 services used by this module. */
final class NachweisCheckNativeServices {
	public const APP = 'nachweischeck';
	public const VERSION = '0.4.3';

	/** @param Closure(string):object $resolve */
	public function __construct(private Closure $resolve) {}

	public function permissions(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\PermissionService');
	}

	public function projects(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\ProjectService');
	}

	public function workPackages(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Db\\WorkPackageMapper');
	}

	public function bookingPackages(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\WorkPackageService');
	}

	public function timeEntries(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\TimeEntryService');
	}

	public function projectMembers(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Db\\ProjectMemberMapper');
	}

	public function deadlines(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\DeadlineService');
	}

	public function receipts(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\ReceiptService');
	}

	public function receiptMapper(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Db\\ReceiptMapper');
	}

	public function finplans(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\FinplanService');
	}

	public function readiness(): object {
		return ($this->resolve)('OCA\\NachweisCheck\\Service\\ReadinessService');
	}
}
