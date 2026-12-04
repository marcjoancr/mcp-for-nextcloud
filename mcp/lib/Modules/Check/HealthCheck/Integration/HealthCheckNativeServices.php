<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Integration;

use Closure;

/** Lazily resolves only native services required by the HealthCheck status read. */
final class HealthCheckNativeServices {
    public const APP = 'logcheck';
    public const VERSION = '1.4.5';

    /** @param Closure(string):object $resolve */
    public function __construct(private Closure $resolve) {}

    public function access(): object {
        return ($this->resolve)('OCA\\LogCheck\\Service\\AccessService');
    }

    public function status(): object {
        return ($this->resolve)('OCA\\LogCheck\\Service\\StatusService');
    }

    public function settings(): object {
        return ($this->resolve)('OCA\\LogCheck\\Service\\SettingsService');
    }

    public function supportsTimedMutes(): bool {
        try {
            $settings = $this->settings();
            return method_exists($settings, 'supportsMcpTimedFingerprintMutes') && $settings->supportsMcpTimedFingerprintMutes();
        } catch (\Throwable) {
            return false;
        }
    }

    public function accumulator(): object {
        return ($this->resolve)('OCA\\LogCheck\\Service\\AccumulatorStore');
    }
}
