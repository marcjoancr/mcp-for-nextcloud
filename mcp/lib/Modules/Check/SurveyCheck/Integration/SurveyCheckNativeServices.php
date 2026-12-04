<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\SurveyCheck\Integration;

use Closure;

/** Lazily resolves only the qualified SurveyCheck 1.0.3 services. */
final class SurveyCheckNativeServices {
	public const APP = 'surveycheck';
	public const VERSION = '1.0.3';

	/** @param Closure(string):object $resolve */
	public function __construct(private Closure $resolve) {}

	public function roles(): object {
		return ($this->resolve)('OCA\\SurveyCheck\\Service\\RoleService');
	}

	public function sanitizer(): object {
		return ($this->resolve)('OCA\\SurveyCheck\\Service\\SanitizeService');
	}

	public function surveys(): object {
		return ($this->resolve)('OCA\\SurveyCheck\\Service\\SurveyService');
	}

	public function results(): object {
		return ($this->resolve)('OCA\\SurveyCheck\\Service\\ResultsService');
	}

	public function questions(): object {
		return ($this->resolve)('OCA\\SurveyCheck\\Db\\QuestionMapper');
	}
}
