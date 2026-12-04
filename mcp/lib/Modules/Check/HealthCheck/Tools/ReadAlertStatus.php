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
use OCA\Mcp\Modules\Check\HealthCheck\Presentation\HealthCheckResult;
use OCA\Mcp\Modules\Check\HealthCheck\Reading\HealthCheckReader;

final class ReadAlertStatus implements Tool {
    public function __construct(private HealthCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return new ToolDefinition(
            'healthcheck_read_alert_status',
            'healthcheck',
            'read',
            'Read the safe HealthCheck alert status.',
            ['type' => 'object', 'properties' => [], 'additionalProperties' => false],
            'logcheck',
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return HealthCheckResult::structured(['status' => $this->reader->readAlertStatus($context->userId)]);
    }
}
