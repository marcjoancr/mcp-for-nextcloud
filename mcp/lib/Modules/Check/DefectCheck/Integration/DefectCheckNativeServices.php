<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\DefectCheck\Integration;

use Closure;

final class DefectCheckNativeServices {
    public const APP = 'defectcheck';
    public const VERSION = '1.0.2';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function access(): object { return ($this->resolve)('OCA\\DefectCheck\\Service\\AccessService'); }
    public function forms(): object { return ($this->resolve)('OCA\\DefectCheck\\Service\\FormService'); }
    public function reports(): object { return ($this->resolve)('OCA\\DefectCheck\\Db\\ReportMapper'); }
    public function fields(): object { return ($this->resolve)('OCA\\DefectCheck\\Db\\FormFieldMapper'); }
    public function answers(): object { return ($this->resolve)('OCA\\DefectCheck\\Service\\AnswerValidator'); }
    public function submissions(): object { return ($this->resolve)('OCA\\DefectCheck\\Service\\SubmissionService'); }
    public function rateLimit(): object { return ($this->resolve)('OCA\\DefectCheck\\Service\\RateLimitService'); }
    public function settings(): object { return ($this->resolve)('OCA\\DefectCheck\\Service\\SettingsService'); }

    public function canSubmit(): bool {
        try {
            return ($this->resolve)('OCA\\DefectCheck\\Service\\TicketcheckClient')->isAvailable();
        } catch (\Throwable) {
            return false;
        }
    }
}
