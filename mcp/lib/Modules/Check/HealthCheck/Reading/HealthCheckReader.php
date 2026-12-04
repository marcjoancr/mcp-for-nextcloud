<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Reading;

use OCA\Mcp\Modules\Check\HealthCheck\Access\HealthCheckAccess;
use OCA\Mcp\Modules\Check\HealthCheck\Integration\HealthCheckNativeServices;

final class HealthCheckReader {
    public function __construct(
        private HealthCheckAccess $access,
        private HealthCheckNativeServices $native,
    ) {}

    /** @return array<string, mixed> */
    public function readAlertStatus(string $uid): array {
        $this->access->assertEntitled($uid);
        $status = $this->native->status()->getStatus();
        return [
            'state' => $status['state'],
            'watch_enabled' => $status['watch_enabled'],
            'backend_supported' => $status['backend_supported'],
            'topology_ok' => $status['topology_ok'],
            'stale' => $status['stale'],
            'alerts_ready' => $status['alerts_ready'],
            'last_check_at' => $status['last_check_at'],
        ];
    }

    public function listFingerprints(string $uid): array {
        $this->access->assertEntitled($uid);
        $window = $this->native->accumulator()->get();
        $items = [];
        foreach (array_slice($window['fingerprints'] ?? [], 0, 100, true) as $fingerprint => $entry) {
            if (!is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1 || !is_array($entry)) {
                continue;
            }
            $items[] = ['fingerprint' => $fingerprint, 'app' => (string)($entry['app'] ?? ''),
                'level' => (int)($entry['level'] ?? 0), 'occurrences' => (int)($entry['count'] ?? 0)];
        }
        return ['firstMatchAt' => $window['first_match_at'] ?? null, 'items' => $items];
    }
}
