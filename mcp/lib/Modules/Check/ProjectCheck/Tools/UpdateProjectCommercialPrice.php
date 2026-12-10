<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\ProjectCheck\Tools;

use OCA\Mcp\Mcp\Tools\Results\ToolResult;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\ProjectCheck\Writing\ProjectCheckCommercialPrice;

final class UpdateProjectCommercialPrice implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private ProjectCheckCommercialPrice $prices) {}

    public static function definition(): ToolDefinition {
        return ProjectCheckDefinitions::build(
            'projectcheck_update_commercial_price',
            'edit',
            'Review and set the commercial price of an existing ProjectCheck project, without changing its internal budget or recording an invoice or payment.',
            [
                'projectId' => ['type' => 'integer', 'minimum' => 1],
                'status' => ['type' => 'string', 'enum' => ['unknown', 'estimated', 'agreed', 'free']],
                'priceType' => ['type' => 'string', 'enum' => ['fixed', 'hourly']],
                'amount' => ['type' => 'string', 'pattern' => '^(0|[1-9][0-9]{0,11})(\\.[0-9]{1,2})?$'],
                'currency' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
            ],
            ['projectId', 'status'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->prices->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        $result = $this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->prices->snapshot(...),
            $this->prices->apply(...), $this->prices->authorize(...), $this->prices->references(...),
        );
        return ToolResult::json($result) + ['structuredContent' => $result];
    }
}
