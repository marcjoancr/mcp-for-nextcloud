<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Modules\Check\MaintenanceCheck\Tools;

use OCA\Mcp\Mcp\Tools\ToolContext;
use OCA\Mcp\Mcp\Tools\ToolDefinition;
use OCA\Mcp\Mcp\Tools\WriteTool;
use OCA\Mcp\Modules\Check\Execution\CheckLocalWrite;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Presentation\MaintenanceCheckResult;
use OCA\Mcp\Modules\Check\MaintenanceCheck\Writing\MaintenanceCheckDrafts;
use OCA\Mcp\Modules\Check\Tools\CheckToolDefinition;

final class CreateWorkOrderDraft implements WriteTool {
    public function __construct(private CheckLocalWrite $writes, private MaintenanceCheckDrafts $drafts) {}

    public static function definition(): ToolDefinition {
        return CheckToolDefinition::build(
            'maintenancecheck',
            'maintenancecheck_create_work_order_draft',
            'create',
            'Create a corrective MaintenanceCheck work order draft for an existing customer after confirmation. Requires office access.',
            [
                'customerId' => ['type' => 'integer', 'minimum' => 1],
                'title' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 255],
            ],
            ['customerId', 'title'],
        );
    }

    public function preview(array $arguments, ToolContext $context): array {
        return $this->writes->preview(self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...));
    }

    public function execute(array $arguments, ToolContext $context): array {
        return MaintenanceCheckResult::structured($this->writes->execute(
            self::definition(), $arguments, $context->userId, $this->drafts->snapshot(...), $this->drafts->apply(...),
            $this->drafts->authorize(...), $this->drafts->references(...),
        ));
    }
}
