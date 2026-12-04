<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\HealthCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\HealthCheck\Integration\HealthCheckNativeServices;
use OCA\Mcp\Modules\Check\HealthCheck\Presentation\HealthCheckResult;
use OCA\Mcp\Modules\Check\HealthCheck\Reading\HealthCheckReader;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class ListAlertFingerprints implements Tool {
    public function __construct(private HealthCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'healthcheck', 'healthcheck_list_alert_fingerprints', 'read',
            'List alert fingerprint identifiers in the current HealthCheck accumulation window, with app, severity and occurrence count.',
            [], [], additionalApp: HealthCheckNativeServices::APP,
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return HealthCheckResult::structured($this->reader->listFingerprints($context->userId));
    }
}
