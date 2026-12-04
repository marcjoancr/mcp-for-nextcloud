<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Writing;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\HealthCheck\Access\HealthCheckAccess;
use OCA\Mcp\Modules\Check\HealthCheck\Integration\HealthCheckNativeServices;

final class HealthCheckTimedMutes {
    public function __construct(private HealthCheckAccess $access, private HealthCheckNativeServices $native) {}

    public function snapshot(array $arguments, string $uid, bool $lock): array {
        $this->authorize($arguments, $uid, []);
        $fingerprint = $arguments['fingerprint'] ?? null;
        $minutes = $arguments['durationMinutes'] ?? null;
        $reason = trim((string)($arguments['reason'] ?? ''));
        if (!is_string($fingerprint) || preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1
            || !is_int($minutes) || $minutes < 1 || $minutes > 1440 || $reason === '' || mb_strlen($reason) > 250) {
            throw new \InvalidArgumentException('Use one HealthCheck fingerprint, 1 to 1440 minutes and a reason of at most 250 characters.');
        }
        $current = $this->native->settings()->mcpTimedMuteState($fingerprint, $uid);
        return [
            'fingerprint' => $fingerprint,
            'durationMinutes' => $minutes,
            'reason' => $reason,
            'version' => $current['version'],
            'previousExpiresAt' => $current['expiresAt'],
        ];
    }

    public function apply(array $state, string $uid): array {
        $saved = $this->native->settings()->putMcpTimedMute(
            $state['fingerprint'], $state['durationMinutes'], $state['reason'], $state['version'], $uid,
        );
        if (!is_int($saved['expiresAt'] ?? null) || $saved['expiresAt'] < 1) {
            throw new \LogicException('HealthCheck did not return a valid expiry time.');
        }
        return ['mute' => ['fingerprint' => $state['fingerprint'], 'expiresAt' => $saved['expiresAt']]];
    }

    public function authorize(array $arguments, string $uid, array $references): void {
        $this->access->assertEntitled($uid);
        if (!$this->native->supportsTimedMutes()) {
            throw new ToolFailure(ToolFailure::FORBIDDEN);
        }
    }

    /** @return array{healthcheck_expires_at: int} */
    public static function references(array $result): array {
        return ['healthcheck_expires_at' => $result['mute']['expiresAt']];
    }
}
