<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Tools;

use OCA\Mcp\Mcp\Tools\Tool;
use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Presentation\MaintenanceCheckResult;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Reading\MaintenanceCheckReader;

final class ListWorkOrders implements Tool {
    public function __construct(private MaintenanceCheckReader $reader) {}

    public static function definition(): ToolDefinition {
        return MaintenanceCheckToolDefinition::build(
            'maintenancecheck_list_work_orders',
            'List work orders you may access with bounded pagination. Results include summary fields only.',
            [
                'query' => ['type' => 'string', 'maxLength' => 128],
                'status' => ['type' => 'string', 'enum' => ['draft', 'planned', 'ready', 'in_progress', 'done', 'cancelled', 'blocked']],
                'kind' => ['type' => 'string', 'enum' => ['preventive', 'corrective', 'inspection', 'other']],
                'priority' => ['type' => 'string', 'enum' => ['low', 'normal', 'high', 'emergency']],
                'from' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'to' => ['type' => 'string', 'pattern' => '^\\d{4}-\\d{2}-\\d{2}$'],
                'openOnly' => ['type' => 'boolean'],
                'mineOnly' => ['type' => 'boolean'],
            ],
        );
    }

    public function execute(array $arguments, ToolContext $context): array {
        return MaintenanceCheckResult::structured($this->reader->listWorkOrders($arguments, $context->userId));
    }
}
