<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HomeCheck\Integration;

use Closure;

/** Lazily resolves only the qualified HomeCheck 1.1.5 services. */
final class HomeCheckNativeServices {
	public const APP = 'homecheck';
	public const VERSION = '1.1.5';

	/** @param Closure(string):object $resolve */
	public function __construct(private Closure $resolve) {}

	public function writeGuard(): object {
		return ($this->resolve)('OCA\\HomeCheck\\Service\\LayoutWriteGuard');
	}

	public function validator(): object {
		return ($this->resolve)('OCA\\HomeCheck\\Service\\LayoutValidator');
	}

	public function merger(): object {
		return ($this->resolve)('OCA\\HomeCheck\\Service\\LayoutMerger');
	}

	public function layout(): object {
		return ($this->resolve)('OCA\\HomeCheck\\Service\\LayoutService');
	}
}
