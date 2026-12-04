<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\HealthCheck\Integration\HealthCheckNativeServices;
use OCA\Mcp\Modules\Check\HealthCheck\Presentation\HealthCheckResult;
use OCA\Mcp\Modules\Check\HealthCheck\Writing\HealthCheckTimedMutes;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class MuteAlertTemporarily implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private HealthCheckTimedMutes $mutes) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'healthcheck', 'healthcheck_mute_alert_temporarily', 'edit',
            'Suppress future occurrences of exactly one HealthCheck fingerprint for a confirmed duration. Requires the native timed mute companion. Existing queued alerts follow their original delivery rules.',
            [
                'fingerprint' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'],
                'durationMinutes' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 1440],
                'reason' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 250],
            ],
            ['fingerprint', 'durationMinutes', 'reason'],
            additionalApp: HealthCheckNativeServices::APP,
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->mutes->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return HealthCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->mutes->snapshot(...), $this->mutes->apply(...),
            $this->mutes->authorize(...), HealthCheckTimedMutes::references(...),
        ));
    }
}
