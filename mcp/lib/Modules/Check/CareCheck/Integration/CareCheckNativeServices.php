<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\CareCheck\Integration;

use Closure;

/** Lazily resolves only the qualified CareCheck 0.4.3 read services. */
final class CareCheckNativeServices {
	public const APP = 'carecheck';
	public const VERSION = '0.4.3';

	/** @param Closure(string):object $resolve */
	public function __construct(private Closure $resolve) {}

	public function acl(): object {
		return ($this->resolve)('OCA\\CareCheck\\Service\\AclService');
	}

	public function tours(): object {
		return ($this->resolve)('OCA\\CareCheck\\Service\\TourService');
	}
}
